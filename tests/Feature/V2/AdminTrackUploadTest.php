<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Services\TrackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Staff often have no customer profile. The customer chunk routes sit behind
 * CustomerVerified, so admin uploads go through their own copy of the route,
 * and the admin available-tracks picker must not dereference a missing profile.
 */
class AdminTrackUploadTest extends TestCase
{
    use RefreshDatabase;

    private function staffWithoutProfile(): User
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'Release Staff'], ['description' => 'test']);

        foreach (['view-releases', 'view-releases-all', 'create-releases', 'edit-releases'] as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh();
    }

    private function unverifiedCustomer(): User
    {
        $user = User::factory()->create();
        $profile = new Profile([
            'firstname' => 'Pending', 'lastname' => 'Customer',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_aggregator' => 1, 'status' => 'pending',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $user;
    }

    private function actingAsJson(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    private function chunkPayload(): array
    {
        return [
            'chunk' => UploadedFile::fake()->create('chunk', 1),
            'index' => 0,
            'filename' => 'abc123',
        ];
    }

    public function test_staff_without_profile_can_upload_chunks_on_the_admin_route(): void
    {
        $this->mock(TrackService::class, function ($mock) {
            $mock->shouldReceive('trackChunkStore')->once();
        });

        $this->actingAsJson($this->staffWithoutProfile())
            ->post('/v2/session/admin/tracks/chunk', $this->chunkPayload())
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_staff_without_profile_is_still_refused_on_the_customer_route(): void
    {
        $this->actingAsJson($this->staffWithoutProfile())
            ->post('/v2/session/tracks/chunk', $this->chunkPayload())
            ->assertStatus(403);
    }

    public function test_customer_cannot_use_the_admin_route(): void
    {
        $this->actingAsJson($this->unverifiedCustomer())
            ->post('/v2/session/admin/tracks/chunk', $this->chunkPayload())
            ->assertStatus(403);

        $this->actingAsJson($this->unverifiedCustomer())
            ->post('/v2/session/admin/tracks/chunk/merge', [
                'filename' => 'abc123', 'totalchunks' => 1, 'hash' => 'x', 'type' => 'full',
            ])
            ->assertStatus(403);
    }

    public function test_unverified_customer_is_refused_on_the_customer_route(): void
    {
        $this->actingAsJson($this->unverifiedCustomer())
            ->post('/v2/session/tracks/chunk', $this->chunkPayload())
            ->assertStatus(403);
    }

    public function test_admin_available_tracks_without_owner_returns_empty_for_staff_without_profile(): void
    {
        $this->actingAsJson($this->staffWithoutProfile())
            ->get('/v2/session/admin/releases/tracks/available')
            ->assertStatus(200)
            ->assertExactJson(['success' => true, 'data' => []]);
    }
}
