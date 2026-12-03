<?php

namespace Tests\Feature\V2;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use App\Models\User\Profile;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Common\Models\Genre;
use App\V2\Domains\Common\Models\Version;

class ReleaseRequestValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\SystemSeeder::class);
    }

    private function createProfile(User $user, array $extra = []): Profile
    {
        $profile = new Profile(array_merge([
            'firstname' => 'Creator',
            'lastname' => 'User',
            'phone' => '1234567890',
            'country' => 'ID',
            'address1' => 'Test Address 1',
            'city' => 'Test City',
            'state' => 'Test State',
            'zip' => '12345',
            'bankname' => 'Test Bank',
            'bankbranch' => 'Test Branch',
            'accountname' => 'Test Account',
            'accountnumber' => '1234567890',
            // The AggregatorPolicy::access gate requires the aggregator feature —
            // tests act as eligible customers, so enable it like the real page
            // route does (a customer without it gets 403 before the wizard).
            'feature_aggregator' => 1, 'status' => 'verified',
        ], $extra));
        $profile->userid = $user->id;
        $profile->save();
        return $profile;
    }

    /**
     * The v2 routes run under the web group with CSRF enabled. The SPA sends
     * X-CSRF-TOKEN from the meta tag plus Accept/X-Requested-With JSON headers
     * (see resources/react/shared/api/client.ts); tests mirror that exactly so
     * Laravel emits the JSON envelope rather than a redirect.
     */
    private function actingAsUser(User $user)
    {
        session()->start(); // csrf_token() needs an active session to return a value
        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    /** @return array{version:int, genre:int} */
    private function activeOptionIds(): array
    {
        return [
            'version' => (int) Version::where('is_active', true)->first()->id,
            'genre' => (int) Genre::where('is_active', true)->first()->id,
        ];
    }

    /**
     * The submit path reads the roster from the track's split sheet, not the
     * legacy tracks.songwriters JSON column. Create that sheet for the tests
     * that exercise songwriter validation.
     */
    private function linkSplitSheet(Track $track, array $members, int $profileId): void
    {
        $sheet = SplitSheet::create([
            'profileid' => $profileId,
            'title' => $track->title,
            'track_id' => $track->id,
            'internal_number' => 'SS-TEST-' . $track->id,
            'state' => 'open',
        ]);

        foreach ($members as $member) {
            Member::create([
                'split_sheet_id' => $sheet->id,
                'name' => $member['name'],
                'role' => $member['role'],
                'share' => $member['share'] ?? 100,
                'email' => $member['email'] ?? null,
            ]);
        }

        $track->split_sheet_id = $sheet->id;
        $track->save();
    }

    /* ------------------------------------------------------------------ */
    /* Draft tier — permissive                                             */
    /* ------------------------------------------------------------------ */

    public function test_customer_saves_draft_with_half_filled_form(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        // Draft: only title is required; everything else may be missing.
        $response = $this->post('/v2/session/releases', [
            'title' => 'Half Filled',
            'status' => 'draft',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('releases', ['title' => 'Half Filled', 'status' => 'draft']);
    }

    public function test_single_keeps_release_level_version_and_pushes_it_to_track(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $nonOriginal = (int) Version::where('id', '!=', 1)->first()->id;

        // The single form picks version at release level; track 0 still carries
        // the default Original (1) because it has no version field.
        $response = $this->post('/v2/session/releases', [
            'type' => 'single',
            'status' => 'draft',
            'version' => $nonOriginal,
            'tracks' => json_encode([[
                'title' => 'Single Song', 'titlelang' => 'id', 'version' => 1,
                'genre' => null, 'subgenre' => null, 'primaryartists' => [],
                'instrumental' => false,
            ]]),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('releases', ['title' => 'Single Song', 'version' => $nonOriginal]);
        $this->assertDatabaseHas('tracks', ['title' => 'Single Song', 'version' => $nonOriginal]);
    }

    public function test_draft_save_rejects_missing_title(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->post('/v2/session/releases', [
            'status' => 'draft',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('part', 'release')
            ->assertJsonPath('message', 'The release needs a title.');
    }

    /* ------------------------------------------------------------------ */
    /* Submit tier — strict                                                */
    /* ------------------------------------------------------------------ */

    public function test_customer_submit_rejects_missing_title(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        // Create a draft that is missing a title, then try to submit.
        $release = Release::create([
            'profileid' => $profile->id,
            'title' => '',
            'status' => 'draft',
            'type' => 'single',
        ]);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $response->assertStatus(422)
            ->assertJsonPath('part', 'release')
            ->assertJsonStructure(['message', 'errors' => ['title']]);
    }

    public function test_customer_submit_rejects_share_total_not_100(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $ids = $this->activeOptionIds();
        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Share Test',
            'status' => 'draft',
            'type' => 'single',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'releaseon' => now()->addDays(15)->format('Y-m-d'),
        ]);

        // Songwriters sum to 50, not 100.
        $track = $release->tracks()->create([
            'title' => 'Share Test',
            'titlelang' => 'id',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'instrumental' => false,
            'lyrics' => 'lyrics',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'songwriters' => [
                ['name' => 'A', 'role' => 'author', 'share' => 50],
            ],
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $this->linkSplitSheet($track, [
            ['name' => 'A', 'role' => 'author', 'share' => 50, 'email' => 'a@example.com'],
        ], $profile->id);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $errors = $response->json('errors');
        $response->assertStatus(422)
            ->assertJsonPath('part', 'track');
        $this->assertSame('Total songwriter share must be 100%.', $errors['tracks.0.songwriters'][0]);
    }

    public function test_customer_submit_rejects_zero_percent_share(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $ids = $this->activeOptionIds();
        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Zero Share',
            'status' => 'draft',
            'type' => 'single',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'releaseon' => now()->addDays(15)->format('Y-m-d'),
        ]);

        $track = $release->tracks()->create([
            'title' => 'Zero Share',
            'titlelang' => 'id',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'instrumental' => false,
            'lyrics' => 'lyrics',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'songwriters' => [
                ['name' => 'A', 'role' => 'author', 'share' => 0],
            ],
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $this->linkSplitSheet($track, [
            ['name' => 'A', 'role' => 'author', 'share' => 0, 'email' => 'a@example.com'],
        ], $profile->id);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $errors = $response->json('errors');
        $response->assertStatus(422);
        $this->assertSame('A songwriter share cannot be 0% — give each songwriter a share between 0 and 100.', $errors['tracks.0.songwriters.0.share'][0]);
    }

    public function test_customer_submit_rejects_duplicate_songwriter_names(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $ids = $this->activeOptionIds();
        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Dup Name',
            'status' => 'draft',
            'type' => 'single',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'releaseon' => now()->addDays(15)->format('Y-m-d'),
        ]);

        $track = $release->tracks()->create([
            'title' => 'Dup Name',
            'titlelang' => 'id',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'instrumental' => false,
            'lyrics' => 'lyrics',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'songwriters' => [
                ['name' => 'Same', 'role' => 'author', 'share' => 50],
                ['name' => 'Same', 'role' => 'composer', 'share' => 50],
            ],
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $this->linkSplitSheet($track, [
            ['name' => 'Same', 'role' => 'author', 'share' => 50, 'email' => 'one@example.com'],
            ['name' => 'Same', 'role' => 'composer', 'share' => 50, 'email' => 'two@example.com'],
        ], $profile->id);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $errors = $response->json('errors');
        $response->assertStatus(422);
        $this->assertSame('Songwriter names must be unique within a split sheet.', $errors['tracks.0.songwriters.1.name'][0]);
    }

    public function test_customer_submit_rejects_duplicate_songwriter_emails(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $ids = $this->activeOptionIds();
        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Dup Email',
            'status' => 'draft',
            'type' => 'single',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'releaseon' => now()->addDays(15)->format('Y-m-d'),
        ]);

        $track = $release->tracks()->create([
            'title' => 'Dup Email',
            'titlelang' => 'id',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'instrumental' => false,
            'lyrics' => 'lyrics',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'songwriters' => [],
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $this->linkSplitSheet($track, [
            ['name' => 'Alice', 'role' => 'author', 'share' => 50, 'email' => 'same@example.com'],
            ['name' => 'Bob', 'role' => 'composer', 'share' => 50, 'email' => 'same@example.com'],
        ], $profile->id);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $errors = $response->json('errors');
        $response->assertStatus(422);
        $this->assertSame('Songwriter emails must be unique within a split sheet.', $errors['tracks.0.songwriters.1.email'][0]);
    }

    public function test_customer_submit_rejects_author_role_on_instrumental_track(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $ids = $this->activeOptionIds();
        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Instrumental',
            'status' => 'draft',
            'type' => 'single',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'releaseon' => now()->addDays(15)->format('Y-m-d'),
        ]);

        $track = $release->tracks()->create([
            'title' => 'Instrumental',
            'titlelang' => 'id',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'instrumental' => true,
            'lyrics' => '',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'songwriters' => [],
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $this->linkSplitSheet($track, [
            ['name' => 'Composer Only', 'role' => 'author', 'share' => 100, 'email' => 'composer@example.com'],
        ], $profile->id);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $errors = $response->json('errors');
        $response->assertStatus(422);
        $this->assertArrayHasKey('tracks.0.songwriters.0.role', $errors);
    }

    public function test_customer_submit_rejects_legacy_option(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        // A release holding a legacy option cannot be submitted — showing it is
        // fine, but saving/submitting it again is rejected outright.
        $version = Version::where('is_active', true)->first();
        $version->update(['is_active' => false]);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Legacy',
            'status' => 'draft',
            'type' => 'single',
            'version' => $version->id,
            'genre' => Genre::where('is_active', true)->first()->id,
            'releaseon' => now()->addDays(15)->format('Y-m-d'),
        ]);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $errors = $response->json('errors');
        $response->assertStatus(422);
        $this->assertSame('The selected version is a legacy option and is no longer available.', $errors['version'][0]);
    }

    /* ------------------------------------------------------------------ */
    /* Authorization (OWASP A01 / IDOR)                                    */
    /* ------------------------------------------------------------------ */

    public function test_customer_cannot_update_another_profiles_release(): void
    {
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);

        $attacker = User::factory()->create();
        $this->createProfile($attacker);
        $this->actingAsUser($attacker);

        $release = Release::create([
            'profileid' => $ownerProfile->id,
            'title' => 'Not Yours',
            'status' => 'draft',
            'type' => 'single',
        ]);

        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Hijacked',
            'status' => 'draft',
        ]);

        $response->assertStatus(404);
        $this->assertDatabaseHas('releases', ['id' => $release->id, 'title' => 'Not Yours']);
    }

    public function test_admin_cannot_submit_another_profiles_release(): void
    {
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);

        // A user with the view-releases permission (admin path).
        $admin = User::factory()->create();
        $this->createProfile($admin);

        $role = \App\Models\Access\Role::firstOrCreate(['name' => 'Admin']);
        $permission = \App\Models\Access\Permission::firstOrCreate(
            ['slug' => 'view-releases'],
            ['name' => 'View Releases'],
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $admin->roles()->syncWithoutDetaching([$role->id]);

        $this->actingAsUser($admin);

        $release = Release::create([
            'profileid' => $ownerProfile->id,
            'title' => 'Not Yours',
            'status' => 'draft',
            'type' => 'single',
        ]);

        // The controller resolves the release via ownedBy() before the policy is
        // consulted, so another profile's release is invisible (404) — with or
        // without the view-releases permission.
        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $response->assertStatus(404);
        $this->assertDatabaseHas('releases', ['id' => $release->id, 'title' => 'Not Yours', 'status' => 'draft']);
    }

    public function test_customer_cannot_submit_released_release(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Already Released',
            'status' => 'released',
            'type' => 'single',
        ]);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $response->assertStatus(404);
    }
}
