<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Contract;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Publishing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The v2 route that streams a contract with its addendum (Lampiran). */
class ContractAddendumTest extends TestCase
{
    use RefreshDatabase;

    private function createProfile(User $user, array $overrides = []): Profile
    {
        $profile = new Profile(array_merge([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'feature_aggregator' => 1,
            'status' => 'verified',
        ], $overrides));
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    /** @param array<int,string> $slugs */
    private function staff(array $slugs): User
    {
        $user = User::factory()->create();
        $this->createProfile($user, ['feature_publishing' => 0, 'feature_aggregator' => 0]);

        $role = Role::firstOrCreate(['name' => 'Role '.implode('-', $slugs)], ['description' => 'test']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh();
    }

    public function test_admin_generates_a_publishing_contract_with_addendum(): void
    {
        $profile = $this->createProfile(User::factory()->create(['email' => 'w@example.com']));
        $admin = $this->staff(['view-publishing', 'generate-contracts']);

        Publishing::create([
            'profileid' => $profile->id,
            'title' => 'A Completed Song',
            'status' => 'completed',
            'source' => 'manual_entry',
            'language' => 'id',
            'sync_license_type' => 'non-exclusive',
            'published_at' => '2026-01-10 10:00:00',
            'contract_expired_at' => '2031-01-10',
        ]);

        $this->actingAs($admin)->post('/admin/publishing/contract/store', [
            'type' => 'publishing', 'profileid' => $profile->id,
            'number' => 4, 'month' => 2, 'year' => 2026,
        ]);

        $contract = Contract::where('type', 'publishing')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get("/v2/admin/contracts/{$contract->id}/pdf")
            ->assertOk();

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_admin_generates_an_aggregator_contract_with_addendum(): void
    {
        $profile = $this->createProfile(User::factory()->create(['email' => 'a@example.com']));
        $admin = $this->staff(['view-releases', 'generate-contracts']);

        $track = Track::create([
            'profileid' => $profile->id,
            'title' => 'A Distributed Song',
            'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist One']],
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'duration' => 200,
        ]);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'A Release',
            'status' => 'released',
            'type' => 'single',
            'releaseddate' => '2026-03-01',
            'contract_expired_at' => '2031-03-01',
        ]);

        $release->tracks()->attach($track->id, ['track_order' => 1]);

        $this->actingAs($admin)->post('/admin/releases/contract/store', [
            'type' => 'aggregator', 'profileid' => $profile->id,
            'number' => 3, 'month' => 3, 'year' => 2026,
        ]);

        $contract = Contract::where('type', 'aggregator')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get("/v2/admin/contracts/{$contract->id}/pdf")
            ->assertOk();

        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
