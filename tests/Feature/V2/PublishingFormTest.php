<?php

namespace Tests\Feature\V2;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use App\Models\Publishing\Publishing;
use App\V2\Domains\Aggregator\Models\Track;

class PublishingFormTest extends TestCase
{
    use RefreshDatabase;

    private function createProfile(User $user): \App\Models\User\Profile
    {
        $profile = new \App\Models\User\Profile([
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

    public function test_form_returns_releases_and_current_user(): void
    {
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->get('/v2/session/publishing/form');

        $response->assertStatus(200);
        $this->assertTrue($response->json('success'));
        $this->assertSame('customer', $response->json('scope'));
        $this->assertSame('creator@example.com', $response->json('currentUser.email'));
        $this->assertSame([], $response->json('releases'));
    }

    public function test_form_rejects_profile_without_publishing_feature(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $profile->feature_publishing = 0;
        $profile->save();
        $this->actingAsUser($user);

        $this->get('/v2/session/publishing/form')->assertStatus(403);
    }

    public function test_manual_entry_creates_no_track_and_hydrates_edit(): void
    {
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->post('/v2/session/publishing', [
            'status' => 'draft',
            'source' => 'manual_entry',
            'title' => 'Manual Song',
            'language' => 'id',
            'isrc' => 'IDAAA2600009',
            'duration_minute' => 3,
            'duration_second' => 45,
            'sample' => 'https://example.com/sample.mp3',
            'primaryartists' => [
                ['name' => 'Artist One', 'social' => 'https://instagram.com/a1', 'spotify' => 'https://open.spotify.com/a1'],
            ],
            'songwriters' => [],
        ]);

        $response->assertStatus(200);
        $publishingId = $response->json('id');

        $this->assertDatabaseMissing('tracks', ['title' => 'Manual Song']);

        $publishing = Publishing::findOrFail($publishingId);
        $this->assertNull($publishing->track_id);
        // v1 Publishing has no cast for the new column: decode it manually.
        $this->assertSame('Artist One', json_decode($publishing->primaryartists, true)[0]['name']);
        $this->assertSame('exclusive', $publishing->sync_license_type);

        $form = $this->get("/v2/session/publishing/{$publishingId}/form");
        $form->assertStatus(200);
        $this->assertSame('Artist One', $form->json('publishing.primaryartists.0.name'));
        $this->assertSame('Manual Song', $form->json('publishing.title'));

        // Re-save with instrumental on and reopen: the flag round-trips too.
        $this->put("/v2/session/publishing/{$publishingId}", [
            'status' => 'draft',
            'source' => 'manual_entry',
            'title' => 'Manual Song',
            'language' => 'id',
            'isrc' => 'IDAAA2600009',
            'instrumental' => true,
            'primaryartists' => [['name' => 'Artist One']],
            'songwriters' => [],
        ])->assertStatus(200);

        $this->assertTrue(
            $this->get("/v2/session/publishing/{$publishingId}/form")->json('publishing.instrumental')
        );
    }

    public function test_old_request_reads_artists_and_instrumental_from_its_track(): void
    {
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $track = Track::create([
            'profileid' => $profile->id, 'title' => 'Old Song', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Old Artist']], 'instrumental' => true,
            'lyrics' => 'x', 'lyriclang' => 'id', 'explicit' => 'non-explicit', 'duration' => 200,
        ]);

        // A row saved before the request kept its own artists: primaryartists is null.
        $publishing = new Publishing(['title' => 'Old Song', 'source' => 'existing_release', 'track_id' => $track->id]);
        $publishing->profileid = $profile->id;
        $publishing->status = 'draft';
        $publishing->save();
        $this->assertNull($publishing->fresh()->primaryartists);

        $this->getJson("/v2/session/publishing/{$publishing->id}/form")
            ->assertStatus(200)
            ->assertJsonPath('publishing.primaryartists.0.name', 'Old Artist')
            ->assertJsonPath('publishing.instrumental', true);
    }

    public function test_submit_skips_all_track_fields_only_for_an_existing_track(): void
    {
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $track = Track::create([
            'profileid' => $profile->id,
            'title' => 'Catalog Song',
            'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist One']],
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'duration' => 0,
        ]);

        // A catalog track with no genre, ISRC, sample or duration on record, and
        // none supplied here either — none of that is checked for an existing track.
        $payload = [
            'status' => 'pending',
            'track_id' => $track->id,
            'title' => 'Catalog Song',
            'language' => 'id',
            'accept_terms' => 'on',
        ];
        $trackFields = ['sample', 'primaryartists', 'duration_minute', 'duration_second', 'genre', 'isrc'];

        $existing = $this->postJson('/v2/session/publishing', $payload + ['source' => 'existing_release']);
        $existing->assertJsonMissingValidationErrors($trackFields);

        // Same track_id, but a manual-entry draft reopened for submit: never treated
        // as an existing track (source decides, not track_id alone), so it is checked.
        $manual = $this->postJson('/v2/session/publishing', $payload + ['source' => 'manual_entry']);
        $manual->assertJsonValidationErrors($trackFields);
    }
}
