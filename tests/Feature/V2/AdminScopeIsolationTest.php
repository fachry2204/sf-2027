<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\SplitSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A user can hold staff permissions AND be a customer with their own records.
 * On the customer pages they are a customer: no profile picker, no status
 * override, no reading another account's catalogue, no relaxed validation.
 *
 * Every assertion here would have failed before AdminScope, because admin
 * behaviour was derived from permissions alone and ignored which surface served
 * the request.
 */
class AdminScopeIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
    }

    private function createProfile(User $user, array $overrides = []): Profile
    {
        $profile = new Profile(array_merge([
            'firstname' => 'Staff', 'lastname' => 'Customer',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_aggregator' => 1, 'feature_publishing' => 1, 'status' => 'verified',
        ], $overrides));
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    /** A user who is BOTH staff and a customer with their own profile. */
    private function staffWhoIsAlsoACustomer(): array
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);

        $role = Role::firstOrCreate(['name' => 'Full Staff'], ['description' => 'test']);

        foreach ([
            'view-releases', 'view-releases-all', 'create-releases', 'edit-releases',
            'manage-releases-status', 'view-publishing', 'create-publishing',
            'edit-publishing', 'manage-publishing-status',
        ] as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user->roles()->syncWithoutDetaching([$role->id]);

        return [$user->fresh(), $profile];
    }

    private function actingAsJson(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    /* ------------------- 1. no staff controls off-surface -------------- */

    public function test_customer_release_form_offers_no_staff_controls(): void
    {
        [$user] = $this->staffWhoIsAlsoACustomer();

        $response = $this->actingAsJson($user)->get('/v2/session/releases/form')->assertStatus(200);

        $this->assertSame('customer', $response->json('scope'));
        $this->assertFalse($response->json('capabilities.canSelectProfile'));
        $this->assertFalse($response->json('capabilities.canSetStatus'));
        $this->assertFalse($response->json('capabilities.canSetAggregator'));
        $this->assertSame([], $response->json('options.profiles'));
    }

    public function test_customer_publishing_form_offers_no_staff_controls(): void
    {
        [$user] = $this->staffWhoIsAlsoACustomer();

        $response = $this->actingAsJson($user)->get('/v2/session/publishing/form')->assertStatus(200);

        $this->assertSame('customer', $response->json('scope'));
        $this->assertFalse($response->json('capabilities.canSelectProfile'));
        $this->assertFalse($response->json('capabilities.canSetStatus'));
        $this->assertSame([], $response->json('options.profiles'));
    }

    public function test_the_admin_form_does_offer_them(): void
    {
        [$user] = $this->staffWhoIsAlsoACustomer();

        $response = $this->actingAsJson($user)->get('/v2/session/admin/releases/form')->assertStatus(200);

        $this->assertSame('admin', $response->json('scope'));
        $this->assertTrue($response->json('capabilities.canSelectProfile'));
        $this->assertTrue($response->json('capabilities.canSetStatus'));
    }

    /* --------------- 2. customer routes grant no admin power ----------- */

    public function test_customer_route_cannot_read_another_profiles_tracks(): void
    {
        [$user] = $this->staffWhoIsAlsoACustomer();

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);
        Track::create([
            'profileid' => $otherProfile->id, 'title' => 'Theirs', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'A']], 'instrumental' => false,
            'lyrics' => 'x', 'lyriclang' => 'id', 'explicit' => 'non-explicit', 'duration' => 100,
        ]);

        $response = $this->actingAsJson($user)
            ->get('/v2/session/releases/tracks/available?profileid='.$otherProfile->id)
            ->assertStatus(200);

        $this->assertSame([], $response->json('data'));
    }

    public function test_customer_route_cannot_read_another_profiles_split_sheets(): void
    {
        [$user] = $this->staffWhoIsAlsoACustomer();

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);
        $sheet = SplitSheet::create([
            'profileid' => $otherProfile->id, 'title' => 'Theirs',
            'internal_number' => 'SS-000950', 'state' => 'ready',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id, 'name' => 'M', 'role' => 'author',
            'share' => 100, 'email' => 'm@example.com',
        ]);

        $response = $this->actingAsJson($user)
            ->get('/v2/session/publishing/split-sheets?profileid='.$otherProfile->id)
            ->assertStatus(200);

        $this->assertSame([], $response->json('data'));
    }

    public function test_customer_route_cannot_open_another_profiles_release(): void
    {
        [$user] = $this->staffWhoIsAlsoACustomer();

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);
        $release = Release::create([
            'profileid' => $otherProfile->id, 'title' => 'Theirs',
            'status' => 'draft', 'type' => 'single',
        ]);

        $this->actingAsJson($user)
            ->get("/v2/session/releases/{$release->id}/form")
            ->assertStatus(404);
    }

    public function test_the_admin_route_can_open_it(): void
    {
        [$user] = $this->staffWhoIsAlsoACustomer();

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);
        $release = Release::create([
            'profileid' => $otherProfile->id, 'title' => 'Theirs',
            'status' => 'draft', 'type' => 'single',
        ]);

        $this->actingAsJson($user)
            ->get("/v2/session/admin/releases/{$release->id}/form")
            ->assertStatus(200);
    }

    public function test_customer_route_still_enforces_the_release_lead_time(): void
    {
        [$user] = $this->staffWhoIsAlsoACustomer();

        // Staff get a relaxed releaseon rule on the admin surface. Here they are
        // acting as a customer, so the 14-day minimum applies to them too.
        $this->actingAsJson($user)
            ->post('/v2/session/releases', [
                'title' => 'Too Soon', 'titlelang' => 'id', 'recordlabel' => 'L',
                'released' => 0, 'type' => 'album', 'status' => 'pending',
                'releaseon' => now()->addDay()->format('Y-m-d'),
                'primaryartists' => [['name' => 'A']],
                'tracks' => json_encode([]),
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['releaseon']]);
    }
}
