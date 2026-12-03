<?php

namespace Tests\Feature\V2;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;

class ReleaseTrackIdentityTest extends TestCase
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

    public function test_edit_existing_track_updates_in_place(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Edit Me', 'status' => 'draft', 'type' => 'album',
        ]);
        $track = $release->tracks()->create([
            'title' => 'Original', 'profileid' => $profile->id,
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 120,
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Edit Me',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                [
                    'id' => $track->id,
                    'title' => 'Renamed',
                    'instrumental' => false,
                    'lyrics' => 'x',
                    'lyriclang' => 'id',
                    'explicit' => 'non-explicit',
                    'duration' => 120,
                    'order' => 0,
                ],
            ]),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('tracks', ['id' => $track->id, 'title' => 'Renamed']);
        $this->assertSame(1, $release->tracks()->count());
    }

    public function test_append_new_track_creates_and_existing_untouched(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Add Track', 'status' => 'draft', 'type' => 'album',
        ]);
        $track = $release->tracks()->create([
            'title' => 'First', 'profileid' => $profile->id,
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 120,
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Add Track',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                [
                    'id' => $track->id,
                    'title' => 'First',
                    'instrumental' => false,
                    'lyrics' => 'x',
                    'lyriclang' => 'id',
                    'explicit' => 'non-explicit',
                    'duration' => 120,
                    'order' => 0,
                ],
                // New track — no id, always created (never matched by position).
                [
                    'title' => 'Second',
                    'instrumental' => false,
                    'lyrics' => 'x',
                    'lyriclang' => 'id',
                    'explicit' => 'non-explicit',
                    'duration' => 120,
                    'order' => 1,
                ],
            ]),
        ]);

        $response->assertStatus(200);
        $this->assertSame(2, $release->tracks()->count());
        $this->assertDatabaseHas('tracks', ['title' => 'Second']);
    }

    public function test_remove_track_detaches_and_reorder_preserved(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Remove', 'status' => 'draft', 'type' => 'album',
        ]);
        $a = $release->tracks()->create([
            'title' => 'A', 'profileid' => $profile->id,
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 120,
        ]);
        $b = $release->tracks()->create([
            'title' => 'B', 'profileid' => $profile->id,
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 120,
        ]);
        $release->tracks()->sync([
            $a->id => ['track_order' => 0],
            $b->id => ['track_order' => 1],
        ]);

        // Payload reorders (B first) and drops A entirely. A is orphaned
        // (no other release references it) so it is deleted, matching v1.
        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Remove',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                [
                    'id' => $b->id,
                    'title' => 'B',
                    'instrumental' => false,
                    'lyrics' => 'x',
                    'lyriclang' => 'id',
                    'explicit' => 'non-explicit',
                    'duration' => 120,
                    'order' => 0,
                ],
            ]),
        ]);

        $response->assertStatus(200);
        $this->assertSame(1, $release->tracks()->count());
        $this->assertSame(
            [$b->id],
            $release->tracks()->get()->pluck('id')->all()
        );
        // Order is B at position 0.
        $this->assertSame(0, $release->tracks()->first()->pivot->track_order);
        // A was orphaned → deleted (v1 cleanup), not left dangling.
        $this->assertDatabaseMissing('tracks', ['id' => $a->id]);
    }

    public function test_forged_track_id_from_another_release_is_rejected(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        // Victim release + track owned by this user (but NOT attached to the
        // release being edited).
        $otherRelease = Release::create([
            'profileid' => $profile->id,
            'title' => 'Victim', 'status' => 'draft', 'type' => 'album',
        ]);
        $foreignTrack = $otherRelease->tracks()->create([
            'title' => 'Foreign', 'profileid' => $profile->id,
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 120,
        ]);
        $otherRelease->tracks()->sync([$foreignTrack->id => ['track_order' => 0]]);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Mine', 'status' => 'draft', 'type' => 'album',
        ]);

        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Mine',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                [
                    'id' => $foreignTrack->id,
                    'title' => 'Hijack',
                    'instrumental' => false,
                    'lyrics' => 'x',
                    'lyriclang' => 'id',
                    'explicit' => 'non-explicit',
                    'duration' => 120,
                    'order' => 0,
                ],
            ]),
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('part', 'track'); // error key is tracks.0.id → track part
        $this->assertSame(
            'Track does not belong to this release.',
            $response->json('errors')['tracks.0.id'][0]
        );
        $this->assertDatabaseMissing('releases', ['id' => $release->id, 'title' => 'Hijack']);
    }
}
