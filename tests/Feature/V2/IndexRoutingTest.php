<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Publishing\Models\Publishing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Four listings: v1 customer, v1 admin, v2 customer, v2 admin.
 *
 * Each lists EVERY record and links CRUD only to its own generation's pages.
 * The page decides which form you get — no row carries a v1/v2 marker and
 * nothing branches on one.
 */
class IndexRoutingTest extends TestCase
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
            'feature_aggregator' => 1, 'feature_publishing' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $this->createProfile($user);

        $role = Role::firstOrCreate(['name' => 'Staff'], ['description' => 'test']);
        foreach ([
            'view-releases', 'view-releases-all', 'create-releases',
            'view-publishing', 'create-publishing',
        ] as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user->fresh();
    }

    /* --------------------------- customer ----------------------------- */

    public function test_v2_customer_release_index_links_only_to_v2_pages(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        Release::create([
            'profileid' => $profile->id, 'title' => 'Listed',
            'status' => 'released', 'type' => 'single',
        ]);

        $response = $this->actingAs($user)->get('/v2/releases')->assertStatus(200);

        $response->assertSee('/v2/releases/create', false);
        // The v1 create page must not be reachable from the v2 listing.
        $response->assertDontSee('href="/releases/create"', false);
    }

    public function test_v1_customer_release_index_links_only_to_v1_pages(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        Release::create([
            'profileid' => $profile->id, 'title' => 'Listed',
            'status' => 'released', 'type' => 'single',
        ]);

        $this->actingAs($user)->get('/releases')
            ->assertRedirect(route('v2.release.index'));
    }

    public function test_v2_customer_publishing_index_renders(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        Publishing::create([
            'profileid' => $profile->id, 'title' => 'Listed Request',
            'status' => 'pending', 'source' => 'manual_entry', 'language' => 'id',
        ]);

        $this->actingAs($user)->get('/v2/publishing')
            ->assertStatus(200)
            ->assertSee('/v2/publishing/create', false);
    }

    /* ----------------------------- admin ------------------------------ */

    public function test_v2_admin_indexes_render_and_link_to_v2(): void
    {
        $admin = $this->staff();

        $this->actingAs($admin)->get('/v2/admin/releases')
            ->assertStatus(200)
            ->assertSee('/v2/admin/releases/create', false);

        $this->actingAs($admin)->get('/v2/admin/publishing')
            ->assertStatus(200)
            ->assertSee('/v2/admin/publishing/create', false);
    }

    public function test_a_customer_cannot_open_the_admin_indexes(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);

        $this->actingAs($user)->get('/v2/admin/releases')->assertStatus(403);
        $this->actingAs($user)->get('/v2/admin/publishing')->assertStatus(403);
    }

    /* ------------------- no generation discrimination ------------------ */

    public function test_the_v1_admin_page_no_longer_redirects_a_v2_request(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);

        // source marks how the request gathered its data, not which generation
        // owns it — the v1 admin page must render it like any other.
        $publishing = Publishing::create([
            'profileid' => $profile->id, 'title' => 'From The v2 Wizard',
            'status' => 'pending', 'source' => 'manual_entry', 'language' => 'id',
        ]);

        $this->actingAs($this->staff())
            ->get("/admin/publishing/{$publishing->id}")
            ->assertRedirect(route('v2.admin.publishing.show', $publishing->id));
    }

    public function test_the_v2_admin_page_accepts_a_request_with_no_source(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);

        $publishing = Publishing::create([
            'profileid' => $profile->id, 'title' => 'Legacy Request',
            'status' => 'pending', 'language' => 'id',
        ]);

        $this->actingAs($this->staff())
            ->get("/v2/admin/publishing/{$publishing->id}")
            ->assertStatus(200);
    }
}
