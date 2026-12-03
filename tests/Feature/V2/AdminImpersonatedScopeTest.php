<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\SplitSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Staff see, and are judged by, exactly what the customer would.
 *
 * There used to be two implementations of "which split sheets may this request
 * use". The customer's allowed sheets they owned OR were named in; the admin's
 * had no membership branch. So staff were held to a stricter rule than the
 * customer whose request it was — a co-writer's request built on another
 * writer's established sheet was invisible to staff and could not be saved.
 */
class AdminImpersonatedScopeTest extends TestCase
{
    use RefreshDatabase;

    private int $isrcSeq = 0;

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

    private function asCustomer(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    private function admin(array $slugs = ['view-publishing', 'create-publishing', 'edit-publishing']): User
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

    private function sheet(int $profileId, string $number, string $state = 'ready'): SplitSheet
    {
        return SplitSheet::create([
            'profileid' => $profileId, 'title' => 'Sheet '.$number,
            'internal_number' => $number, 'state' => $state,
        ]);
    }

    private function member(SplitSheet $sheet, string $email, array $overrides = []): Member
    {
        return Member::create(array_merge([
            'split_sheet_id' => $sheet->id, 'name' => 'Writer',
            'role' => 'author', 'share' => 100, 'email' => $email,
        ], $overrides));
    }

    private function payload(User $user, array $overrides = []): array
    {
        return array_merge([
            'status' => 'draft',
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
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 100],
            ],
        ], $overrides);
    }

    /* ------------------------------------------------------------------ */

    /**
     * The core regression: A owns one sheet and is a NAMED MEMBER of B's. Both
     * lists must hold both sheets.
     */
    public function test_admin_and_customer_see_the_same_sheet_list(): void
    {
        $a = User::factory()->create(['email' => 'a@example.com']);
        $b = User::factory()->create(['email' => 'b@example.com']);
        $profileA = $this->createProfile($a);
        $profileB = $this->createProfile($b);

        $own = $this->sheet($profileA->id, 'SS-A');
        $this->member($own, 'a@example.com');

        $coWritten = $this->sheet($profileB->id, 'SS-B', 'established');
        $this->member($coWritten, 'b@example.com');
        $this->member($coWritten, 'a@example.com', ['name' => 'A Writer', 'share' => 50]);

        $customerIds = collect($this->asCustomer($a)
            ->getJson('/v2/session/publishing/split-sheets')
            ->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->flushHeaders();

        $adminIds = collect($this->actingAs($this->admin())
            ->getJson("/v2/session/admin/publishing/split-sheets?profileid={$profileA->id}")
            ->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$own->id, $coWritten->id], $customerIds);
        $this->assertSame($customerIds, $adminIds, 'Staff must see exactly what the customer sees.');
    }

    public function test_a_co_writer_sheet_is_listed_for_staff_and_selectable(): void
    {
        $a = User::factory()->create(['email' => 'a@example.com']);
        $b = User::factory()->create(['email' => 'b@example.com']);
        $profileA = $this->createProfile($a);
        $profileB = $this->createProfile($b);

        $coWritten = $this->sheet($profileB->id, 'SS-B', 'established');
        $this->member($coWritten, 'a@example.com');

        $rows = $this->actingAs($this->admin())
            ->getJson("/v2/session/admin/publishing/split-sheets?profileid={$profileA->id}")
            ->assertOk()->json('data');

        $row = collect($rows)->firstWhere('id', $coWritten->id);

        $this->assertNotNull($row, 'The co-writer sheet must be listed.');
        $this->assertTrue($row['selectable'], 'An established sheet they are a member of is selectable.');
        $this->assertFalse($row['editable'], 'Membership does not grant editing.');
        $this->assertSame($profileB->id, $row['profileid'], 'The owner is surfaced.');
    }

    /** The bug as reported: guardOwnership used to refuse this outright. */
    public function test_staff_can_save_a_request_using_a_co_writer_sheet(): void
    {
        $a = User::factory()->create(['email' => 'a@example.com']);
        $b = User::factory()->create(['email' => 'b@example.com']);
        $profileA = $this->createProfile($a);
        $profileB = $this->createProfile($b);

        $coWritten = $this->sheet($profileB->id, 'SS-B', 'established');
        $this->member($coWritten, 'a@example.com');

        $this->asCustomer($this->admin());

        $this->putJson('/v2/session/admin/publishing', [])->assertStatus(405);

        $this->postJson('/v2/session/admin/publishing', $this->payload($a, [
            'profileid' => $profileA->id,
            'split_sheet_id' => $coWritten->id,
            'source' => 'established_split',
        ]))->assertOk();
    }

    public function test_staff_cannot_use_a_sheet_the_owner_could_not(): void
    {
        $a = User::factory()->create(['email' => 'a@example.com']);
        $stranger = User::factory()->create(['email' => 'stranger@example.com']);
        $profileA = $this->createProfile($a);
        $profileStranger = $this->createProfile($stranger);

        // A is not a member, and does not own it.
        $theirs = $this->sheet($profileStranger->id, 'SS-X', 'established');
        $this->member($theirs, 'stranger@example.com');

        $this->asCustomer($this->admin());

        $this->postJson('/v2/session/admin/publishing', $this->payload($a, [
            'profileid' => $profileA->id,
            'split_sheet_id' => $theirs->id,
            'source' => 'established_split',
        ]))->assertStatus(422);
    }

    /**
     * NOT tested: a profile with no user account.
     *
     * user_profiles.userid is NOT NULL, so the state cannot be created — the
     * resolver's guard against it is unreachable today. It is kept because
     * falling back to the acting staff member would silently restore the
     * asymmetry this whole change removes, and because the cost is one branch.
     */

    public function test_a_missing_profile_returns_422_not_500(): void
    {
        $this->actingAs($this->admin())
            ->getJson('/v2/session/admin/publishing/split-sheets?profileid=999999')
            ->assertStatus(422)
            ->assertJsonPath('errors.profileid.0', 'That customer no longer exists.');
    }

    public function test_the_resolver_refuses_rather_than_falling_back(): void
    {
        $resolver = app(\App\V2\Domains\Publishing\Services\SubjectResolver::class);

        // Falling back to the acting user is the failure mode worth guarding:
        // it would judge a customer's record through the staff member's eyes.
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $resolver->forProfile(999999);
    }

    /**
     * The track picker leaked the same way the sheet picker did.
     *
     * The query is scoped by profile, but every track embeds its split sheet, and
     * the sheet's selectable/isMember flags were answered about whoever called
     * the endpoint. Judged as the admin — neither owner nor member of any
     * customer's sheet — every track reported itself unusable.
     */
    public function test_the_track_picker_judges_sheets_through_the_owner(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        $sheet = $this->sheet($profile->id, 'SS-T', 'ready');
        $this->member($sheet, 'owner@example.com');

        $track = \App\V2\Domains\Aggregator\Models\Track::create([
            'profileid' => $profile->id,
            'title' => 'Catalog Song',
            'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist One']],
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'isrc' => 'IDAAA2600900',
            'iswc' => 'T0000000900',
            'duration' => 210,
            'split_sheet_id' => $sheet->id,
        ]);

        $release = \App\V2\Domains\Aggregator\Models\Release::create([
            'profileid' => $profile->id,
            'title' => 'Released Album',
            'status' => 'released',
            'type' => 'album',
            'releaseddate' => '2026-01-01',
        ]);
        $release->tracks()->attach($track->id, ['track_order' => 0]);

        $releases = $this->actingAs($this->admin())
            ->getJson("/v2/session/admin/publishing/form?profileid={$profile->id}")
            ->assertOk()
            ->json('releases');

        $embedded = collect($releases)->flatMap(fn ($r) => $r['tracks'])
            ->firstWhere('isrc', 'IDAAA2600900');

        $this->assertNotNull($embedded, 'The released track must be offered.');
        $this->assertTrue(
            $embedded['splitSheet']['selectable'],
            'The owner owns and is a member of this sheet, so the track is usable.',
        );
        $this->assertTrue($embedded['splitSheet']['isMember']);
    }
}
