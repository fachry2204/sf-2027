<?php

namespace Tests\Feature\V2;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;

class ExistingTrackAttachTest extends TestCase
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
            'feature_aggregator' => 1, 'status' => 'verified',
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

    private function makeCatalogTrack(int $profileId, string $title = 'Catalog Song'): Track
    {
        return Track::create([
            'profileid' => $profileId,
            'title' => $title,
            'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist']],
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'isrc' => 'IDAAA2600001',
            'iswc' => 'T0000000001',
            'duration' => 210,
        ]);
    }

    public function test_attach_existing_track_creates_no_new_row(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $catalog = $this->makeCatalogTrack($profile->id);
        $trackCountBefore = Track::count();

        $response = $this->post('/v2/session/releases', [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                [
                    'isExisting' => true,
                    'existingTrackId' => $catalog->id,
                    'order' => 0,
                ],
            ]),
        ]);

        $response->assertStatus(200);

        // No new track row was created — the catalog row is attached directly.
        $this->assertSame($trackCountBefore, Track::count());

        $release = Release::where('title', 'Compilation')->firstOrFail();
        $this->assertTrue($release->tracks()->where('tracks.id', $catalog->id)->exists());
        $this->assertSame(1, $release->tracks()->count());
        // The pivot records the picker linkage.
        $pivot = $release->tracks()->where('tracks.id', $catalog->id)->first()->pivot;
        $this->assertTrue((bool) $pivot->is_existing);
        $this->assertSame(0, (int) $pivot->track_order);
    }

    public function test_edit_reload_roundtrips_is_existing_and_details(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $catalog = $this->makeCatalogTrack($profile->id, 'Sunrise');

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Compilation', 'status' => 'draft', 'type' => 'album',
        ]);
        $release->tracks()->attach($catalog->id, ['track_order' => 0, 'is_existing' => true]);

        $response = $this->get("/v2/session/releases/{$release->id}/form");

        $response->assertStatus(200);
        $track = $response->json('release.tracks.0');
        $this->assertTrue($track['isExisting']);
        $this->assertSame($catalog->id, $track['existingTrackId']);
        $this->assertSame('Sunrise', $track['title']);
        $this->assertSame(210, $track['duration']);
    }

    public function test_removing_existing_track_detaches_but_keeps_source_row(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $catalog = $this->makeCatalogTrack($profile->id);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Compilation', 'status' => 'draft', 'type' => 'album',
        ]);
        $release->tracks()->attach($catalog->id, ['track_order' => 0, 'is_existing' => true]);

        // Save with an empty tracks payload → the attached track is removed.
        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([]),
        ]);

        $response->assertStatus(200);
        $this->assertSame(0, $release->tracks()->count());
        // The source catalog row survives.
        $this->assertDatabaseHas('tracks', ['id' => $catalog->id, 'title' => 'Catalog Song']);
    }

    public function test_foreign_existing_track_is_rejected(): void
    {
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);
        $this->actingAsUser($owner);

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);
        $foreign = $this->makeCatalogTrack($otherProfile->id, 'Not Yours');

        $response = $this->post('/v2/session/releases', [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                ['isExisting' => true, 'existingTrackId' => $foreign->id, 'order' => 0],
            ]),
        ]);

        $response->assertStatus(422);
        $this->assertSame(
            'The selected existing track is not available.',
            $response->json('errors')['tracks.0.existingTrackId'][0]
        );
        $this->assertDatabaseMissing('releases', ['title' => 'Compilation']);
    }

    public function test_resaving_reloaded_existing_track_does_not_duplicate(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $catalog = $this->makeCatalogTrack($profile->id);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Compilation', 'status' => 'draft', 'type' => 'album',
        ]);
        $release->tracks()->attach($catalog->id, ['track_order' => 0, 'is_existing' => true]);

        // Simulate the reloaded form: the attached row's own id + isExisting.
        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                [
                    'id' => $catalog->id,
                    'isExisting' => true,
                    'existingTrackId' => $catalog->id,
                    'order' => 0,
                ],
            ]),
        ]);

        $response->assertStatus(200);
        $this->assertSame(1, $release->tracks()->count());
        $this->assertSame(1, Track::count());
    }
}
