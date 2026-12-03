<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\File;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\SplitSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** Admin create/edit/delete of v2 releases on a customer's behalf. */
class AdminReleaseCrudTest extends TestCase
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
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_aggregator' => 1, 'status' => 'verified',
        ], $overrides));
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    /** @param array<int,string> $slugs */
    private function staff(array $slugs): User
    {
        $user = User::factory()->create();
        $this->createProfile($user, ['feature_aggregator' => 0]);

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

    private function actingAsJson(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    private function makeTrack(int $profileId, array $overrides = []): Track
    {
        return Track::create(array_merge([
            'profileid' => $profileId,
            'title' => 'Song', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist One']],
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 200,
        ], $overrides));
    }

    private function makeRelease(int $profileId, array $overrides = []): Release
    {
        return Release::create(array_merge([
            'profileid' => $profileId, 'title' => 'A Release',
            'status' => 'draft', 'type' => 'single',
        ], $overrides));
    }

    private function makeSheet(int $profileId, string $title = 'My Split'): SplitSheet
    {
        return SplitSheet::create([
            'profileid' => $profileId,
            'title' => $title,
            'internal_number' => 'SS-ADMIN-'.$profileId,
            'state' => 'open',
        ]);
    }

    /* ------------------------------------------------------------------ */

    public function test_admin_creates_a_release_for_another_profile(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        $admin = $this->staff(['create-releases']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/releases', [
                'title' => 'Staff Made', 'profileid' => $customerProfile->id,
                'released' => 0, 'type' => 'single', 'tracks' => json_encode([]),
            ])
            ->assertStatus(200);

        $release = Release::where('title', 'Staff Made')->firstOrFail();
        $this->assertSame((int) $customerProfile->id, (int) $release->profileid);
    }

    public function test_admin_edits_a_release_in_any_status(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $release = $this->makeRelease($customerProfile->id, ['status' => 'released']);

        $admin = $this->staff(['edit-releases']);

        $this->actingAsJson($admin)
            ->put("/v2/session/admin/releases/{$release->id}", [
                'title' => 'Renamed After Release', 'profileid' => $customerProfile->id,
                'released' => 0, 'type' => 'single', 'tracks' => json_encode([]),
            ])
            ->assertStatus(200);

        $this->assertSame('Renamed After Release', $release->fresh()->title);
    }

    public function test_admin_can_set_every_release_status(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);
        $admin = $this->staff(['edit-releases', 'manage-releases-status']);

        // Includes draft -> released, which the status machine forbids: the
        // override is a repair tool and deliberately skips canTransitionTo().
        foreach (['pending', 'review', 'uploading', 'released', 'rejected', 'revision', 'draft'] as $status) {
            $release = $this->makeRelease($customerProfile->id);

            $this->actingAsJson($admin)
                ->put("/v2/session/admin/releases/{$release->id}", [
                    'title' => 'S', 'profileid' => $customerProfile->id, 'status' => $status,
                    'released' => 0, 'type' => 'single', 'tracks' => json_encode([]),
                ])
                ->assertStatus(200);

            $this->assertSame($status, $release->fresh()->status, "failed for {$status}");
        }
    }

    public function test_reassigning_the_owner_is_logged(): void
    {
        $a = User::factory()->create();
        $aProfile = $this->createProfile($a);
        $b = User::factory()->create();
        $bProfile = $this->createProfile($b);

        $release = $this->makeRelease($aProfile->id);
        $admin = $this->staff(['edit-releases']);

        Log::shouldReceive('info')
            ->once()
            ->withArgs(fn ($message, $context = []) => $message === 'Admin reassigned record owner.'
                && (int) $context['from'] === (int) $aProfile->id
                && (int) $context['to'] === (int) $bProfile->id);
        Log::shouldReceive('info')->zeroOrMoreTimes();
        Log::shouldReceive('warning')->zeroOrMoreTimes();
        Log::shouldReceive('error')->zeroOrMoreTimes();

        $this->actingAsJson($admin)
            ->put("/v2/session/admin/releases/{$release->id}", [
                'title' => 'Moved', 'profileid' => $bProfile->id,
                'released' => 0, 'type' => 'single', 'tracks' => json_encode([]),
            ])
            ->assertStatus(200);

        $this->assertSame((int) $bProfile->id, (int) $release->fresh()->profileid);
    }

    public function test_admin_can_save_a_customers_split_sheet(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        // The sheet belongs to the customer the release is being built for, not
        // the staff member operating the form. The save must judge visibility
        // against the owner, not the caller.
        $sheet = $this->makeSheet($customerProfile->id);

        $admin = $this->staff(['create-releases']);

        $this->actingAsJson($admin)
            ->post('/v2/session/admin/releases', [
                'title' => 'Customer Split', 'profileid' => $customerProfile->id,
                'released' => 0, 'type' => 'album',
                'tracks' => json_encode([
                    [
                        'title' => 'Track One',
                        'instrumental' => false,
                        'lyrics' => 'x',
                        'lyriclang' => 'id',
                        'explicit' => 'non-explicit',
                        'duration' => 120,
                        'split_sheet_id' => $sheet->id,
                        'order' => 0,
                    ],
                ]),
            ])
            ->assertStatus(200);

        $track = Track::where('title', 'Track One')->firstOrFail();
        $this->assertSame($sheet->id, (int) $track->split_sheet_id);
    }

    /* ---------------------------- deletion ---------------------------- */

    public function test_delete_removes_an_unused_track_and_its_files(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        $release = $this->makeRelease($customerProfile->id);
        $track = $this->makeTrack($customerProfile->id);
        $release->tracks()->attach([$track->id => ['track_order' => 0]]);

        $file = File::create([
            'profileid' => $customerProfile->id,
            'owner_id' => $track->id, 'owner_type' => \App\Models\Track::class,
            'type' => 'full', 'name' => 'a.wav', 'identifier' => 'files/a.wav', 'size' => 1,
        ]);

        $admin = $this->staff(['delete-releases']);
        $this->actingAsJson($admin)->delete("/v2/session/admin/releases/{$release->id}")->assertStatus(200);

        $this->assertNull(Release::find($release->id));
        $this->assertNull(Track::find($track->id));
        $this->assertNull(File::find($file->id));
    }

    public function test_delete_keeps_a_track_used_by_another_release(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        $track = $this->makeTrack($customerProfile->id);
        $doomed = $this->makeRelease($customerProfile->id);
        $other = $this->makeRelease($customerProfile->id, ['title' => 'Keeps It']);
        $doomed->tracks()->attach([$track->id => ['track_order' => 0]]);
        $other->tracks()->attach([$track->id => ['track_order' => 0]]);

        $admin = $this->staff(['delete-releases']);
        $this->actingAsJson($admin)->delete("/v2/session/admin/releases/{$doomed->id}")->assertStatus(200);

        $this->assertNotNull(Track::find($track->id));
        $this->assertDatabaseMissing('release_track', ['release_id' => $doomed->id]);
        $this->assertDatabaseHas('release_track', ['release_id' => $other->id, 'track_id' => $track->id]);
    }

    public function test_delete_keeps_a_track_used_by_a_publishing_request(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        $track = $this->makeTrack($customerProfile->id);
        $release = $this->makeRelease($customerProfile->id);
        $release->tracks()->attach([$track->id => ['track_order' => 0]]);

        // publishings.track_id is nullOnDelete, so the database would happily
        // detach rather than refuse — the guard has to be in PHP.
        Publishing::create([
            'profileid' => $customerProfile->id, 'track_id' => $track->id,
            'title' => 'Req', 'status' => 'pending', 'source' => 'existing_release',
            'language' => 'id',
        ]);

        $admin = $this->staff(['delete-releases']);
        $this->actingAsJson($admin)->delete("/v2/session/admin/releases/{$release->id}")->assertStatus(200);

        $this->assertNotNull(Track::find($track->id));
    }

    public function test_delete_preview_reports_what_survives(): void
    {
        $customer = User::factory()->create();
        $customerProfile = $this->createProfile($customer);

        $release = $this->makeRelease($customerProfile->id);
        $doomedTrack = $this->makeTrack($customerProfile->id, ['title' => 'Goes']);
        $sharedTrack = $this->makeTrack($customerProfile->id, ['title' => 'Stays']);
        $other = $this->makeRelease($customerProfile->id, ['title' => 'Other']);

        $release->tracks()->attach([$doomedTrack->id => ['track_order' => 0], $sharedTrack->id => ['track_order' => 1]]);
        $other->tracks()->attach([$sharedTrack->id => ['track_order' => 0]]);

        $admin = $this->staff(['delete-releases']);
        $response = $this->actingAsJson($admin)
            ->get("/v2/session/admin/releases/{$release->id}/delete-preview")
            ->assertStatus(200);

        $this->assertSame(['Goes'], $response->json('tracks_deleted'));
        $this->assertSame(1, $response->json('tracks_kept'));
    }

    public function test_admin_cannot_attach_another_customers_track(): void
    {
        $a = User::factory()->create();
        $aProfile = $this->createProfile($a);
        $b = User::factory()->create();
        $bProfile = $this->createProfile($b);

        // A's track, offered on a release being assigned to B. The wizard clears
        // the form on reassignment; this is the server backstop behind that.
        $track = $this->makeTrack($aProfile->id, ['title' => 'Belongs To A']);

        $admin = $this->staff(['create-releases']);

        // Album, not single: a single lifts its metadata from tracks[0], which an
        // attach-only payload does not carry.
        $this->actingAsJson($admin)
            ->post('/v2/session/admin/releases', [
                'title' => 'Wrong Owner', 'profileid' => $bProfile->id,
                'released' => 0, 'type' => 'album',
                'tracks' => json_encode([
                    ['isExisting' => true, 'existingTrackId' => $track->id, 'order' => 0],
                ]),
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('releases', ['title' => 'Wrong Owner']);
    }

    /* -------------------------- authorization ------------------------- */

    public function test_a_customer_cannot_reach_the_admin_routes(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        $release = $this->makeRelease($profile->id);

        $this->actingAsJson($customer)->get('/v2/session/admin/releases/form')->assertStatus(403);
        $this->actingAsJson($customer)->post('/v2/session/admin/releases', [])->assertStatus(403);
        $this->actingAsJson($customer)->put("/v2/session/admin/releases/{$release->id}", [])->assertStatus(403);
        $this->actingAsJson($customer)->delete("/v2/session/admin/releases/{$release->id}")->assertStatus(403);
    }

    public function test_staff_without_the_specific_permission_are_refused(): void
    {
        $customer = User::factory()->create();
        $profile = $this->createProfile($customer);
        $release = $this->makeRelease($profile->id);

        // Staff, but holding only a read permission.
        $admin = $this->staff(['view-releases']);

        $this->actingAsJson($admin)->post('/v2/session/admin/releases', [])->assertStatus(403);
        $this->actingAsJson($admin)->put("/v2/session/admin/releases/{$release->id}", [])->assertStatus(403);
        $this->actingAsJson($admin)->delete("/v2/session/admin/releases/{$release->id}")->assertStatus(403);
    }

    public function test_bootstrap_profile_list_is_capped_and_searchable(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $u = User::factory()->create();
            $this->createProfile($u, ['firstname' => 'Bulk', 'lastname' => "User{$i}"]);
        }

        $admin = $this->staff(['create-releases']);

        $form = $this->actingAsJson($admin)->get('/v2/session/admin/releases/form')->assertStatus(200);
        $this->assertCount(100, $form->json('options.profiles'));

        $search = $this->actingAsJson($admin)->get('/v2/session/admin/profiles?q=User7')->assertStatus(200);
        $this->assertNotEmpty($search->json('data'));
        foreach ($search->json('data') as $row) {
            $this->assertStringContainsString('User7', $row['name']);
        }
    }

    public function test_a_customer_cannot_search_profiles(): void
    {
        $customer = User::factory()->create();
        $this->createProfile($customer);

        $this->actingAsJson($customer)->get('/v2/session/admin/profiles?q=a')->assertStatus(403);
    }
}
