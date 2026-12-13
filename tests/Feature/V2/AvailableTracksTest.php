<?php

namespace Tests\Feature\V2;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use App\Models\File;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\SplitSheet;

class AvailableTracksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\SystemSeeder::class);
    }

    private function createProfile(User $user): \App\Models\User\Profile
    {
        $profile = new \App\Models\User\Profile([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_aggregator' => 1,
            // CustomerVerified gates these routes on profile status; the default
            // 'pending' would 403 before the endpoint is reached.
            'status' => 'verified',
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

    private function makeTrack(int $profileId, array $overrides = []): Track
    {
        $track = Track::create(array_merge([
            'profileid' => $profileId,
            'title' => 'Default Track',
            'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist One'], ['name' => 'Artist Two']],
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'isrc' => 'IDAAA2600001',
            'iswc' => 'T0000000001',
            'duration' => 125,
        ], $overrides));

        return $track;
    }

    private function makeReleasedRelease(int $profileId, Track $track, array $overrides = []): Release
    {
        $release = Release::create(array_merge([
            'profileid' => $profileId,
            'title' => 'Released Album',
            'status' => 'released',
            'type' => 'album',
            'releaseddate' => '2026-01-01',
        ], $overrides));

        $release->tracks()->attach($track->id, ['track_order' => 0]);
        return $release;
    }

    private function attachCover(Release $release, int $profileId): File
    {
        $file = File::create([
            'disk' => 'local',
            'identifier' => 'covers/' . $release->id . '.jpg',
            'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'type' => 'cover',
            'owner_id' => $release->id,
            'owner_type' => \App\Models\Release::class,
            'profileid' => $profileId,
        ]);
        return $file;
    }

    public function test_available_tracks_match_tracksummary_shape_with_cover(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $track = $this->makeTrack($profile->id);
        $release = $this->makeReleasedRelease($profile->id, $track);
        $cover = $this->attachCover($release, $profile->id);

        $response = $this->get('/v2/session/releases/tracks/available');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');

        $item = $response->json('data.0');
        $this->assertSame((int) $track->id, $item['id']);
        $this->assertSame('Default Track', $item['title']);
        $this->assertSame('Artist One, Artist Two', $item['performer']);
        $this->assertNull($item['genre']);
        $this->assertSame('id', $item['language']);
        $this->assertSame('IDAAA2600001', $item['isrc']);
        $this->assertSame('T0000000001', $item['iswc']);
        $this->assertFalse($item['instrumental']);
        $this->assertSame(2, $item['duration_minute']);
        $this->assertSame(5, $item['duration_second']);
        $this->assertNull($item['sample']);
        $this->assertSame([], $item['songwriters']);
        $this->assertFalse($item['isInContract']);
        $this->assertNull($item['contractDetails']);
        $this->assertNull($item['splitSheet']);
        $this->assertSame(
            route('file.access', ['file' => $cover->id, 'hash' => hash_hmac('sha256', $cover->id.'|'.$cover->updated_at, config('app.key'))]),
            $item['coverUrl']
        );
    }

    public function test_cover_uses_latest_released_release_not_draft(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $track = $this->makeTrack($profile->id);

        // Draft release with a cover — must NOT be used.
        $draft = $this->makeReleasedRelease($profile->id, $track, ['status' => 'draft', 'releaseddate' => '2026-02-01']);
        $this->attachCover($draft, $profile->id);

        // Two released releases; the newest releaseddate wins.
        $older = $this->makeReleasedRelease($profile->id, $track, ['releaseddate' => '2026-01-01']);
        $this->attachCover($older, $profile->id);
        $newer = $this->makeReleasedRelease($profile->id, $track, ['releaseddate' => '2026-06-01']);
        $newerCover = $this->attachCover($newer, $profile->id);

        $response = $this->get('/v2/session/releases/tracks/available');

        // The cover resolves to the newest RELEASED release — never the draft.
        $this->assertSame(
            route('file.access', ['file' => $newerCover->id, 'hash' => hash_hmac('sha256', $newerCover->id.'|'.$newerCover->updated_at, config('app.key'))]),
            $response->json('data.0.coverUrl')
        );
    }

    public function test_search_matches_title_and_isrc(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $a = $this->makeTrack($profile->id, ['title' => 'Sunrise', 'isrc' => 'IDAAA2600001']);
        $b = $this->makeTrack($profile->id, ['title' => 'Midnight', 'isrc' => 'IDAAA2600002']);
        $this->makeReleasedRelease($profile->id, $a);
        $this->makeReleasedRelease($profile->id, $b);

        $byTitle = $this->get('/v2/session/releases/tracks/available?q=Sunrise');
        $byTitle->assertJsonCount(1, 'data');
        $this->assertSame('Sunrise', $byTitle->json('data.0.title'));

        $byIsrc = $this->get('/v2/session/releases/tracks/available?q=IDAAA2600002');
        $byIsrc->assertJsonCount(1, 'data');
        $this->assertSame('Midnight', $byIsrc->json('data.0.title'));

        $none = $this->get('/v2/session/releases/tracks/available?q=zzz');
        $none->assertJsonCount(0, 'data');
    }

    public function test_other_profiles_tracks_never_appear(): void
    {
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);

        $mine = $this->makeTrack($ownerProfile->id, ['title' => 'Mine']);
        $theirs = $this->makeTrack($otherProfile->id, ['title' => 'Theirs']);
        $this->makeReleasedRelease($ownerProfile->id, $mine);
        $this->makeReleasedRelease($otherProfile->id, $theirs);

        $this->actingAsUser($owner);

        $response = $this->get('/v2/session/releases/tracks/available');
        $response->assertJsonCount(1, 'data');
        $this->assertSame('Mine', $response->json('data.0.title'));
    }

    public function test_limit_bounds_response_when_no_search(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        for ($i = 1; $i <= 5; $i++) {
            $track = $this->makeTrack($profile->id, ['title' => "Track {$i}"]);
            $this->makeReleasedRelease($profile->id, $track);
        }

        // The HTTP endpoint uses the service default (200). The service cap is
        // exercised directly with a small limit to prove the bounding works.
        $service = app(\App\V2\Domains\Aggregator\Services\TrackService::class);
        $tracks = $service->getAvailableTracks($user, limit: 3);

        $this->assertCount(3, $tracks);
    }

    public function test_customer_profileid_param_is_ignored(): void
    {
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);

        $mine = $this->makeTrack($ownerProfile->id, ['title' => 'Mine']);
        $theirs = $this->makeTrack($otherProfile->id, ['title' => 'Theirs']);
        $this->makeReleasedRelease($ownerProfile->id, $mine);
        $this->makeReleasedRelease($otherProfile->id, $theirs);

        $this->actingAsUser($owner);

        // A customer passing another profile's id must still see only their own.
        $response = $this->get('/v2/session/releases/tracks/available?profileid=' . $otherProfile->id);
        $response->assertJsonCount(1, 'data');
        $this->assertSame('Mine', $response->json('data.0.title'));
    }

    public function test_admin_profileid_param_is_honored(): void
    {
        $admin = User::factory()->create();
        $adminProfile = $this->createProfile($admin);

        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        // Reading ANOTHER profile's catalogue is cross-customer access, so it is
        // gated on view-releases-all. This used to key on $user->is_admin, i.e.
        // "holds any role at all" — plain view-releases was enough by accident.
        $this->grantPermissions($admin, ['view-releases-all']);

        $this->actingAsUser($admin);

        $mine = $this->makeTrack($adminProfile->id, ['title' => 'Mine']);
        $theirs = $this->makeTrack($customerProfile->id, ['title' => 'Theirs']);
        $this->makeReleasedRelease($adminProfile->id, $mine);
        $this->makeReleasedRelease($customerProfile->id, $theirs);

        // Without profileid the admin sees their own.
        $own = $this->get('/v2/session/releases/tracks/available');
        $own->assertJsonCount(1, 'data');
        $this->assertSame('Mine', $own->json('data.0.title'));

        // With profileid they see the customer's catalog.
        $scoped = $this->get('/v2/session/admin/releases/tracks/available?profileid=' . $customerProfile->id);
        $scoped->assertJsonCount(1, 'data');
        $this->assertSame('Theirs', $scoped->json('data.0.title'));
    }

    /** Staff without view-releases-all get their own catalogue, not the target's. */
    public function test_staff_without_view_releases_all_cannot_scope_by_profile(): void
    {
        $staff = User::factory()->create();
        $staffProfile = $this->createProfile($staff);

        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        // Staff, but only by role membership — no cross-customer permission.
        $this->grantPermissions($staff, ['view-reporting']);

        $this->actingAsUser($staff);

        $mine = $this->makeTrack($staffProfile->id, ['title' => 'Mine']);
        $theirs = $this->makeTrack($customerProfile->id, ['title' => 'Theirs']);
        $this->makeReleasedRelease($staffProfile->id, $mine);
        $this->makeReleasedRelease($customerProfile->id, $theirs);

        $scoped = $this->get('/v2/session/admin/releases/tracks/available?profileid=' . $customerProfile->id);
        $scoped->assertJsonCount(1, 'data');
        $this->assertSame('Mine', $scoped->json('data.0.title'));
    }

    /** Attach a role carrying the given permission slugs. */
    private function grantPermissions(User $user, array $slugs): void
    {
        $role = \App\Models\Access\Role::firstOrCreate(
            ['name' => 'Role '.implode('-', $slugs)],
            ['description' => 'test'],
        );

        foreach ($slugs as $slug) {
            $permission = \App\Models\Access\Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->syncWithoutDetaching([$role->id]);
    }

    public function test_track_carries_its_split_sheet(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = SplitSheet::create([
            'profileid' => $profile->id,
            'title' => 'Shared Sheet',
            'internal_number' => 'SS-001',
            'state' => 'ready',
            'iswc' => 'T1234567890',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id,
            'name' => 'Owner',
            'role' => 'author',
            'share' => 100,
            'email' => 'owner@example.com',
        ]);

        $track = $this->makeTrack($profile->id, ['split_sheet_id' => $sheet->id]);
        $this->makeReleasedRelease($profile->id, $track);

        $embedded = $this->get('/v2/session/releases/tracks/available')->json('data.0.splitSheet');

        // The whole sheet is reachable from the track …
        $this->assertSame((int) $sheet->id, $embedded['id']);
        $this->assertSame('Shared Sheet', $embedded['label']);
        $this->assertSame('ready', $embedded['state']);
        $this->assertTrue($embedded['selectable']);
        $this->assertTrue($embedded['isMember']);
        $this->assertSame('owner@example.com', $embedded['members'][0]['email']);

        // … except its own track list, which is what would make the pair recurse.
        $this->assertArrayNotHasKey('associatedTracks', $embedded);
    }
}
