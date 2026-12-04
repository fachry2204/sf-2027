<?php

namespace Tests\Feature\V2;

use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A customer saves content; only the submit route and staff move a release's status. */
class CustomerReleaseStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\SystemSeeder::class);
    }

    private function release(string $status): Release
    {
        $user = User::factory()->create();
        $profile = new Profile([
            'firstname' => 'Creator', 'lastname' => 'User', 'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S', 'zip' => '12345', 'bankname' => 'B',
            'bankbranch' => 'BB', 'accountname' => 'A', 'accountnumber' => '1',
            'feature_aggregator' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        session()->start();
        $this->actingAs($user)->withHeader('X-CSRF-TOKEN', csrf_token())->withHeader('Accept', 'application/json');

        return Release::create(['profileid' => $profile->id, 'title' => 'Mine', 'status' => $status, 'type' => 'album']);
    }

    private function payload(Release $release, string $status): array
    {
        $track = $release->tracks()->create(['title' => 'T', 'profileid' => $release->profileid, 'duration' => 1]);
        // Only a track from an already published release may be attached again.
        $old = Release::create(['profileid' => $release->profileid, 'title' => 'Old', 'status' => 'released', 'type' => 'single']);
        $old->tracks()->sync([$track->id => ['track_order' => 0]]);

        return [
            'title' => 'Mine', 'titlelang' => 'id', 'recordlabel' => 'L', 'type' => 'album', 'status' => $status,
            'releaseon' => now()->addDays(30)->toDateString(), 'cover_url' => 'anything',
            'primaryartists' => json_encode([['name' => 'A']]),
            'tracks' => json_encode([['isExisting' => true, 'existingTrackId' => $track->id]]),
        ];
    }

    public function test_a_customer_cannot_publish_their_own_draft_by_saving(): void
    {
        $release = $this->release('draft');

        $this->put("/v2/session/releases/{$release->id}", $this->payload($release, 'released'))->assertOk();

        $this->assertSame('draft', $release->fresh()->status);
    }

    public function test_a_customer_cannot_move_a_rejected_release_back_by_saving(): void
    {
        $release = $this->release('rejected');

        $this->put("/v2/session/releases/{$release->id}", $this->payload($release, 'pending'))->assertOk();

        $this->assertSame('rejected', $release->fresh()->status);
    }
}
