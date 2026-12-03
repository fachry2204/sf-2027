<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Services\FileService;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Services\SignatureResolver;
use App\V2\Domains\Publishing\Services\SigningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\V2\Concerns\CompletesPublishingReview;
use Tests\TestCase;

/**
 * Where a signature is after approval.
 *
 * ReviewService::recordEstablishment() re-owns every signature file from the
 * signee to the establishment record, so it survives a later delete of the
 * request. Every screen still looked on the signee, found nothing, and reported
 * "None Provided" — for exactly the requests holding the most evidence. The same
 * blind spot made the "no signatures were collected" banner fire on rounds that
 * had genuinely run.
 */
class SigneeSignatureResolutionTest extends TestCase
{
    use CompletesPublishingReview;
    use RefreshDatabase;

    private int $isrcSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
        Storage::fake('files');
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

    private function actingAsUser(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    private function admin(array $slugs = ['view-publishing', 'manage-publishing-status', 'edit-publishing']): User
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

    private function payload(User $user, array $overrides = []): array
    {
        return array_merge([
            'status' => 'pending',
            'source' => 'manual_entry',
            'title' => 'Manual Song',
            'language' => 'id',
            'isrc' => 'IDAAA26'.str_pad((string) ++$this->isrcSeq, 5, '0', STR_PAD_LEFT),
            'sample' => 'https://example.com/sample.mp3',
            'genre' => 1,
            'duration_minute' => 3,
            'duration_second' => 45,
            'primaryartists' => [['name' => 'Artist One', 'social' => 'https://instagram.com/a1']],
            'accept_terms' => 'on',
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ], $overrides);
    }

    /** Submitted, then genuinely signed with a real file attached. */
    private function signedRequest(User $user, ?SplitSheet $sheet = null): Publishing
    {
        $id = $this->postJson('/v2/session/publishing', $this->payload($user, $sheet ? ['split_sheet_id' => $sheet->id] : []))
            ->assertStatus(200)->json('id');

        $publishing = Publishing::findOrFail($id);
        $coWriter = $publishing->signees()->where('email', 'co@example.com')->sole();

        FileService::store(
            UploadedFile::fake()->image('signature.png'),
            $coWriter,
            $publishing->requestor,
            'signature',
            'files',
        );

        app(SigningService::class)->approve($coWriter->fresh(), true);

        return $publishing->refresh();
    }

    /* ------------------------------------------------------------------ */

    public function test_signatures_resolve_after_approval(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $admin = $this->admin();
        $this->flushHeaders();
        $this->actingAs($admin)->put(...$this->completion($publishing->id))
            ->assertSessionHasNoErrors();

        $round = $publishing->fresh()->currentRound->load('signees.signature');
        $coWriter = $round->signees->firstWhere('email', 'co@example.com');

        // The file stays reachable through the signee (no re-owning)…
        $this->assertNotNull($coWriter->signature);

        // …and the resolver finds it there too.
        $map = app(SignatureResolver::class)->forRound($round);
        $this->assertArrayHasKey((int) $coWriter->id, $map);
        $this->assertNotNull($map[(int) $coWriter->id]);
    }

    public function test_the_banner_is_absent_when_a_round_actually_ran(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $admin = $this->admin();
        $this->flushHeaders();
        $this->actingAs($admin)->put(...$this->completion($publishing->id));

        $round = $publishing->fresh()->currentRound->load('signees.signature');
        $coWriter = $round->signees->firstWhere('email', 'co@example.com');
        $file = app(SignatureResolver::class)->forRound($round)[(int) $coWriter->id];

        $this->actingAs($admin)
            ->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertOk()
            ->assertDontSee('No signatures were collected')
            // …and the co-writer's image is rendered rather than reported missing.
            // The requester's own signee auto-accepted at submit and never signed,
            // so "None Provided" is still correct for that row.
            ->assertSee(route('file.access', [
                'file' => $file,
                'hash' => sha1($file->id.'|'.$file->updated_at),
            ]), false);
    }

    public function test_the_banner_is_present_for_an_established_sheet_reuse(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        // An established sheet is used as is: the round opens already completed
        // and nobody is ever asked to sign.
        $sheet = SplitSheet::create([
            'profileid' => $profile->id, 'title' => 'Agreed',
            'internal_number' => 'SS-900', 'state' => 'established',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id, 'name' => $user->full_name,
            'role' => 'author', 'share' => 100, 'email' => $user->email,
        ]);

        // The roster comes from the sheet at submit, but the request still has to
        // carry one to validate.
        $id = $this->postJson('/v2/session/publishing', $this->payload($user, [
            'split_sheet_id' => $sheet->id,
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
            ],
        ]))->assertStatus(200)->json('id');

        $this->flushHeaders();
        $this->actingAs($this->admin())
            ->get(route('v2.admin.publishing.show', $id))
            ->assertOk()
            ->assertSee('No signing round was opened for this request');
    }

    public function test_an_amendment_row_does_not_shadow_the_evidence(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $admin = $this->admin();
        $this->flushHeaders();
        $this->actingAs($admin)->put(...$this->completion($publishing->id));

        $sheet = $publishing->fresh()->splitSheet;

        $this->actingAs($admin)->putJson(
            "/v2/session/admin/publishing/split-sheets/{$sheet->id}",
            [
                'profileid' => $profile->id,
                'reason' => 'Correcting the split after a mis-keyed share.',
                'members' => [
                    ['name' => $user->full_name, 'email' => $user->email, 'role' => 'author', 'share' => 60],
                    ['name' => 'Co Writer', 'email' => 'co@example.com', 'role' => 'author', 'share' => 40],
                ],
            ],
        )->assertOk();

        // The amendment row is newer and owns no files. Resolving by "latest row
        // for this sheet" would report no signatures at all from here on.
        $round = $publishing->fresh()->currentRound->load('signees.signature');
        $coWriter = $round->signees->firstWhere('email', 'co@example.com');

        $map = app(SignatureResolver::class)->forRound($round);
        $this->assertArrayHasKey((int) $coWriter->id, $map);
    }

    public function test_the_guest_signature_route_still_serves_after_approval(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $coWriter = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->flushHeaders();
        $this->actingAs($this->admin())->put(...$this->completion($publishing->id));

        $this->get(route('v2.sign.publishing.signature', $coWriter->token))
            ->assertOk();
    }

    public function test_the_detail_pages_carry_no_orphaned_style_hooks(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $admin = $this->admin();
        $this->flushHeaders();
        // Approving writes the history entry, so the collapsible section renders
        // at all — it is hidden entirely when a request has no history yet.
        $this->actingAs($admin)->put(...$this->completion($publishing->id))
            ->assertSessionHasNoErrors();

        // Publishing history owns its timeline CSS. Check the definition ships
        // with the detail page, while unrelated orphaned hooks stay absent.
        foreach ([
            $this->actingAs($admin)->get(route('v2.admin.publishing.show', $publishing->id)),
            $this->actingAs($user)->get(route('v2.publishing.show', $publishing->id)),
        ] as $response) {
            $response->assertOk()
                ->assertSee('.release-timeline {', false)
                ->assertDontSee('class="songwriter-number', false)
                ->assertDontSee('class="section-toggle', false)
                ->assertSee('Request History');
        }
    }

    /**
     * The evidence must not claim an edited roster is what was signed.
     *
     * recordEstablishment() freezes the signees together with their signature
     * files. Staff may change terms after signing and no re-signing is required,
     * so without this the record would attach a genuine signature to figures the
     * person never saw.
     */
    public function test_the_establishment_records_an_edit_after_signing(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $coWriter = $publishing->signees()->where('email', 'co@example.com')->sole();
        $coWriter->forceFill(['share' => 30, 'edited_after_signing_at' => now()])->save();

        $admin = $this->admin();
        $this->flushHeaders();
        $this->actingAs($admin)->put(...$this->completion($publishing->id))
            ->assertSessionHasNoErrors();

        $entry = collect(
            \App\V2\Domains\Publishing\Models\SplitSheetEstablishment::original()->sole()->roster
        )->firstWhere('email', 'co@example.com');

        $this->assertNotNull($entry['edited_after_signing_at']);
        $this->assertNotNull($entry['signature_file_id'], 'The signature is still genuine.');
    }

    public function test_an_unedited_roster_carries_no_stamp(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $admin = $this->admin();
        $this->flushHeaders();
        $this->actingAs($admin)->put(...$this->completion($publishing->id));

        foreach (\App\V2\Domains\Publishing\Models\SplitSheetEstablishment::original()->sole()->roster as $entry) {
            $this->assertNull($entry['edited_after_signing_at']);
        }
    }
}
