<?php

namespace Tests\Feature\V2;

use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Customer hard-delete of v2 publishing requests: draft + rejected only. */
class PublishingCustomerDeleteTest extends TestCase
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

    private function request(int $profileId, string $status): Publishing
    {
        return Publishing::create([
            'profileid' => $profileId,
            'title' => "Req {$status}",
            'status' => $status,
            'source' => 'manual_entry',
            'language' => 'id',
        ]);
    }

    public function test_customer_can_delete_their_own_draft(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $request = $this->request($profile->id, 'draft');

        $this->actingAs($user)
            ->delete(route('v2.publishing.destroy', $request->id))
            ->assertRedirect(route('v2.publishing.index'));

        $this->assertDatabaseMissing('publishings', ['id' => $request->id]);
    }

    public function test_customer_can_delete_their_own_rejected(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $request = $this->request($profile->id, 'rejected');

        $this->actingAs($user)
            ->delete(route('v2.publishing.destroy', $request->id))
            ->assertRedirect(route('v2.publishing.index'));

        $this->assertDatabaseMissing('publishings', ['id' => $request->id]);
    }

    public function test_customer_cannot_delete_their_own_pending(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $request = $this->request($profile->id, 'pending');

        $this->actingAs($user)
            ->delete(route('v2.publishing.destroy', $request->id))
            ->assertNotFound();

        $this->assertDatabaseHas('publishings', ['id' => $request->id]);
    }

    public function test_customer_cannot_delete_their_own_review(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $request = $this->request($profile->id, 'review');

        $this->actingAs($user)
            ->delete(route('v2.publishing.destroy', $request->id))
            ->assertNotFound();

        $this->assertDatabaseHas('publishings', ['id' => $request->id]);
    }

    public function test_customer_cannot_delete_their_own_completed(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $request = $this->request($profile->id, 'completed');

        $this->actingAs($user)
            ->delete(route('v2.publishing.destroy', $request->id))
            ->assertNotFound();

        $this->assertDatabaseHas('publishings', ['id' => $request->id]);
    }

    public function test_customer_cannot_delete_another_profiles_request(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $ownerProfile = $this->createProfile($owner);
        $request = $this->request($ownerProfile->id, 'draft');

        $stranger = User::factory()->create(['email' => 'stranger@example.com']);
        $this->createProfile($stranger);

        $this->actingAs($stranger)
            ->delete(route('v2.publishing.destroy', $request->id))
            ->assertNotFound();

        $this->assertDatabaseHas('publishings', ['id' => $request->id]);
    }

    public function test_unauthenticated_delete_redirects_to_login(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);
        $request = $this->request($profile->id, 'draft');

        $this->delete(route('v2.publishing.destroy', $request->id))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('publishings', ['id' => $request->id]);
    }
}
