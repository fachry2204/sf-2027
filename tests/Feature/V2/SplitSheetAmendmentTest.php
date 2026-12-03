<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Staff amendment of a split sheet's roster.
 *
 * The sheet decides who gets paid; the establishment record holds what was
 * actually signed. An amendment must move the first without touching the second,
 * and must never run while a signing round would overwrite it at approval.
 */
class SplitSheetAmendmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
    }

    private function createProfile(User $user): Profile
    {
        $profile = new Profile([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    private function admin(array $slugs = ['view-publishing', 'edit-publishing']): User
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'Admin '.uniqid(), 'description' => 'Admin']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->attach($permission->id);
        }
        $admin->roles()->attach($role->id);

        return $admin->fresh();
    }

    private function sheetWithThree(int $profileId, array $overrides = []): SplitSheet
    {
        $sheet = SplitSheet::create(array_merge([
            'profileid' => $profileId,
            'title' => 'Senja di Jakarta',
            'internal_number' => 'SS-000012',
            'state' => 'established',
        ], $overrides));

        foreach ([['Ayu', 'ayu@example.com', 50], ['Bima', 'bima@example.com', 30], ['Citra', 'citra@example.com', 20]] as [$name, $email, $share]) {
            Member::create([
                'split_sheet_id' => $sheet->id, 'name' => $name,
                'role' => 'author', 'share' => $share, 'email' => $email,
            ]);
        }

        return $sheet->load('members');
    }

    /** The roster as signed, frozen at approval. */
    private function originalEstablishment(SplitSheet $sheet, ?int $roundId = 31): SplitSheetEstablishment
    {
        return SplitSheetEstablishment::create([
            'split_sheet_id' => $sheet->id,
            'publishing_id' => null,
            'signing_round_id' => $roundId,
            'kind' => 'established',
            'established_by' => null,
            'established_at' => now()->subMonth(),
            'roster' => [
                ['name' => 'Ayu', 'email' => 'ayu@example.com', 'role' => 'author', 'share' => 50.0],
                ['name' => 'Bima', 'email' => 'bima@example.com', 'role' => 'author', 'share' => 30.0],
                ['name' => 'Citra', 'email' => 'citra@example.com', 'role' => 'author', 'share' => 20.0],
            ],
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function correctedRoster(): array
    {
        return [
            ['name' => 'Ayu', 'email' => 'ayu@example.com', 'role' => 'author', 'share' => 50],
            ['name' => 'Bima', 'email' => 'bima@example.com', 'role' => 'author', 'share' => 25],
            ['name' => 'Citra', 'email' => 'citra@example.com', 'role' => 'author', 'share' => 25],
        ];
    }

    private function amend(User $admin, SplitSheet $sheet, int $profileId, array $overrides = [])
    {
        return $this->actingAs($admin)->putJson(
            "/v2/session/admin/publishing/split-sheets/{$sheet->id}",
            array_merge([
                'profileid' => $profileId,
                'reason' => 'Correction per the email from Ayu on 29 September.',
                'members' => $this->correctedRoster(),
            ], $overrides),
        );
    }

    /* ------------------------------------------------------------------ */

    public function test_amending_an_established_sheet_updates_the_members(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        $shares = $sheet->fresh()->members->pluck('share', 'name')
            ->map(fn ($s) => (float) $s)->all();

        $this->assertSame(['Ayu' => 50.0, 'Bima' => 25.0, 'Citra' => 25.0], $shares);
    }

    public function test_the_original_establishment_is_left_untouched(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);
        $original = $this->originalEstablishment($sheet);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        $roster = collect($original->fresh()->roster)->pluck('share', 'name')
            ->map(fn ($s) => (float) $s)->all();

        // Still the roster as signed, not the corrected one.
        $this->assertSame(['Ayu' => 50.0, 'Bima' => 30.0, 'Citra' => 20.0], $roster);
        $this->assertSame('established', $original->fresh()->kind);
    }

    public function test_an_amendment_row_is_appended(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);
        $this->originalEstablishment($sheet);
        $admin = $this->admin();

        $this->amend($admin, $sheet, $profile->id)->assertOk();

        $amendment = SplitSheetEstablishment::amendment()
            ->where('split_sheet_id', $sheet->id)->sole();

        $this->assertNull($amendment->signing_round_id);
        $this->assertNull($amendment->publishing_id);
        $this->assertSame($admin->id, (int) $amendment->established_by);
        $this->assertStringContainsString('Correction per the email', $amendment->reason);

        // Nobody signed this roster, so it carries no signature reference.
        foreach ($amendment->roster as $entry) {
            $this->assertArrayNotHasKey('signature_file_id', $entry);
            $this->assertArrayNotHasKey('accepted_at', $entry);
        }
    }

    public function test_every_request_using_the_sheet_gets_a_history_entry(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        $ids = [];
        foreach (['One', 'Two', 'Three'] as $title) {
            $p = new Publishing(['title' => $title, 'status' => 'completed']);
            $p->profileid = $profile->id;
            $p->split_sheet_id = $sheet->id;
            $p->save();
            $ids[] = $p->id;
        }

        $admin = $this->admin();
        $this->amend($admin, $sheet, $profile->id)->assertOk();

        $rows = PublishingHistory::where('action', 'adminAmendSplitSheet')->get();

        $this->assertCount(3, $rows);
        $this->assertEqualsCanonicalizing($ids, $rows->pluck('publishing_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame($admin->id, (int) $rows->first()->user_id);
        // The message must carry the before and after, not just "it changed".
        $this->assertStringContainsString('Bima 30%', $rows->first()->message);
        $this->assertStringContainsString('Bima 25%', $rows->first()->message);
    }

    public function test_amending_a_ready_sheet_records_no_amendment_row(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id, ['state' => 'ready']);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        // A ready sheet is not an amendment — it is a plain edit. Only an
        // established sheet diverges from a signed agreement and needs a row.
        $this->assertSame(0, SplitSheetEstablishment::where('split_sheet_id', $sheet->id)->count());
        $this->assertSame(0, PublishingHistory::where('action', 'adminAmendSplitSheet')->count());
    }

    public function test_an_open_sheet_is_amendable_too(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id, ['state' => 'open']);

        $this->amend($this->admin(), $sheet, $profile->id)->assertOk();

        $this->assertSame(25.0, (float) $sheet->fresh()->members->firstWhere('name', 'Bima')->share);
    }

    public function test_shares_not_totalling_100_are_accepted(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id, [
            'members' => [
                ['name' => 'Ayu', 'email' => 'ayu@example.com', 'role' => 'author', 'share' => 40],
                ['name' => 'Bima', 'email' => 'bima@example.com', 'role' => 'author', 'share' => 30],
            ],
        ])->assertOk();

        // Warned in the UI, never blocked: staff edits are unrestricted by decision.
        $this->assertSame(70.0, (float) $sheet->fresh()->members->sum('share'));
    }

    public function test_a_reason_is_required(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id, ['reason' => 'too short'])
            ->assertStatus(422);

        $this->assertSame(30.0, (float) $sheet->fresh()->members->firstWhere('name', 'Bima')->share);
    }

    public function test_the_endpoint_is_closed_to_a_user_without_edit_publishing(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        $this->amend($this->admin(['view-publishing']), $sheet, $profile->id)
            ->assertForbidden();
    }

    public function test_a_sheet_belonging_to_another_customer_is_refused(): void
    {
        $owner = $this->createProfile(User::factory()->create());
        $other = $this->createProfile(User::factory()->create(['email' => 'other@example.com']));
        $sheet = $this->sheetWithThree($owner->id);

        // Mistyping the customer must not silently reprice someone else's catalogue.
        $this->amend($this->admin(), $sheet, $other->id)->assertStatus(422);

        $this->assertSame(30.0, (float) $sheet->fresh()->members->firstWhere('name', 'Bima')->share);
    }

    public function test_usage_is_refused_for_another_customer(): void
    {
        $owner = $this->createProfile(User::factory()->create());
        $other = $this->createProfile(User::factory()->create(['email' => 'other@example.com']));
        $sheet = $this->sheetWithThree($owner->id);

        $this->actingAs($this->admin())
            ->getJson("/v2/session/admin/publishing/split-sheets/{$sheet->id}/usage?profileid={$other->id}")
            ->assertForbidden();
    }

    public function test_usage_lists_the_affected_requests(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        $p = new Publishing(['title' => 'Senja', 'status' => 'completed']);
        $p->profileid = $profile->id;
        $p->split_sheet_id = $sheet->id;
        $p->save();

        $data = $this->actingAs($this->admin())
            ->getJson("/v2/session/admin/publishing/split-sheets/{$sheet->id}/usage?profileid={$profile->id}")
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $data['count']);
        $this->assertSame('established', $data['state']);
        $this->assertFalse($data['locked']);
        // The list, not only the count — the panel shows what it is about to reprice.
        $this->assertSame(
            [['id' => $p->id, 'title' => 'Senja', 'status' => 'completed']],
            $data['requests'],
        );
    }

    public function test_a_sheet_held_by_an_open_round_cannot_be_amended(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id, [
            'state' => 'ready',
            'lock_reason' => 'Locked by request #418',
        ]);

        $this->amend($this->admin(), $sheet, $profile->id)->assertStatus(422);

        // Approval would rebuild the sheet from the round's signees and delete the
        // amendment silently, so nothing may be written here.
        $this->assertSame(30.0, (float) $sheet->fresh()->members->firstWhere('name', 'Bima')->share);
        $this->assertSame(0, SplitSheetEstablishment::amendment()->count());
    }

    public function test_a_failure_returns_json_not_a_crash_page(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id, [
            'state' => 'ready',
            'lock_reason' => 'Locked by request #418',
        ]);

        $response = $this->amend($this->admin(), $sheet, $profile->id)->assertStatus(422);

        $this->assertIsArray($response->json());
        $this->assertStringContainsString('signing round', json_encode($response->json()));
    }

    /**
     * A request pointing at the sheet, enough for the admin detail page to render.
     *
     * `language` is set explicitly: the column's default is a country code, which
     * the page's language_name accessor hands to Languages::getName() and which
     * blows up. Real requests store the lowercase language code.
     */
    private function requestFor(Profile $profile, SplitSheet $sheet): Publishing
    {
        $p = new Publishing([
            'title' => 'Senja di Jakarta',
            'status' => 'completed',
            'language' => 'id',
        ]);
        $p->profileid = $profile->id;
        $p->split_sheet_id = $sheet->id;
        $p->save();

        return $p;
    }

    private const BANNER = 'The current split differs from what was signed';

    public function test_the_banner_is_silent_when_the_amendment_predates_the_signing(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id, ['state' => 'ready']);
        $publishing = $this->requestFor($profile, $sheet);
        $admin = $this->admin(['view-publishing', 'edit-publishing']);

        // Amended while still ready — this writes a kind:amended row (gate #I3).
        $this->amend($admin, $sheet, $profile->id)->assertOk();

        // …and only signed afterwards, so the establishment row is NEWER and the
        // signed roster is the last word. Warning here would be a false claim
        // about money on a page staff are meant to trust.
        $sheet->forceFill(['state' => 'established'])->save();
        $this->originalEstablishment($sheet);

        $this->actingAs($admin)
            ->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertOk()
            ->assertDontSee(self::BANNER);
    }

    public function test_the_banner_fires_when_the_amendment_follows_the_signing(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);
        $publishing = $this->requestFor($profile, $sheet);
        $admin = $this->admin(['view-publishing', 'edit-publishing']);

        $this->originalEstablishment($sheet);
        $this->amend($admin, $sheet, $profile->id)->assertOk();

        $this->actingAs($admin)
            ->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertOk()
            ->assertSee(self::BANNER)
            ->assertSee('Correction per the email');
    }

    public function test_signed_by_user_id_cannot_be_mass_assigned(): void
    {
        $signee = new \App\V2\Domains\Publishing\Models\Signee([
            'full_name' => 'Ayu',
            'email' => 'ayu@example.com',
            'role' => 'author',
            'share' => 50,
            'signed_by_user_id' => 99,
            'signed_on_behalf_reason' => 'forged',
        ]);

        $this->assertNull($signee->signed_by_user_id);
        $this->assertNull($signee->signed_on_behalf_reason);
    }

    /**
     * An amendment is not a share editor: staff may add and remove people and
     * change every field. The server always accepted this; the form used to
     * offer only the share column.
     */
    public function test_an_amendment_can_change_the_whole_roster(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        $this->amend($this->admin(), $sheet, $profile->id, [
            'members' => [
                // Kept, but every field changed.
                [
                    'name' => 'Ayu Lestari', 'email' => 'ayu.new@example.com',
                    'role' => 'author_composer', 'share' => 40,
                    'publisher' => 'Nada Publishing', 'lmk' => 'WAMI',
                    'phone' => '081200000001', 'ktp_num' => '3171000000000009',
                ],
                // Bima and Citra dropped; a new writer added in their place.
                [
                    'name' => 'Dewi Anggraini', 'email' => 'dewi@example.com',
                    'role' => 'composer', 'share' => 60,
                    'publisher' => 'Suara Musik', 'lmk' => 'KCI',
                ],
            ],
        ])->assertOk();

        $members = $sheet->fresh()->members->keyBy('name');

        $this->assertCount(2, $members, 'Removals and additions both apply.');
        $this->assertNull($members->get('Bima'));

        $ayu = $members->get('Ayu Lestari');
        $this->assertSame('author_composer', $ayu->role);
        $this->assertSame('ayu.new@example.com', $ayu->email);
        $this->assertSame('Nada Publishing', $ayu->publisher);
        $this->assertSame('WAMI', $ayu->lmk);
        $this->assertSame('081200000001', $ayu->phone);
        $this->assertSame(40.0, (float) $ayu->share);

        $this->assertSame('composer', $members->get('Dewi Anggraini')->role);
    }

    public function test_an_amendment_cannot_empty_the_sheet(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        // Deleting a sheet is a different action; min:1 refuses this.
        $this->amend($this->admin(), $sheet, $profile->id, ['members' => []])
            ->assertStatus(422);

        $this->assertCount(3, $sheet->fresh()->members);
    }

    /**
     * The response SHAPE, not just the status.
     *
     * jsonSuccess() merges its payload into the envelope, so these keys sit at
     * the top level — while usage() beside it nests under `data`. The client was
     * typed against the wrong one of the two and crashed on
     * "Cannot read properties of undefined (reading 'affectedRequests')".
     */
    public function test_the_amend_response_carries_its_keys_at_the_top_level(): void
    {
        $profile = $this->createProfile(User::factory()->create());
        $sheet = $this->sheetWithThree($profile->id);

        $p = new Publishing(['title' => 'Senja', 'status' => 'completed', 'language' => 'id']);
        $p->profileid = $profile->id;
        $p->split_sheet_id = $sheet->id;
        $p->save();

        $body = $this->amend($this->admin(), $sheet, $profile->id)->assertOk()->json();

        $this->assertTrue($body['success']);
        $this->assertArrayHasKey('establishmentId', $body);
        $this->assertArrayHasKey('affectedRequests', $body);
        $this->assertSame(1, $body['affectedRequests']);
        $this->assertArrayNotHasKey('data', $body, 'jsonSuccess does not nest.');
    }
}
