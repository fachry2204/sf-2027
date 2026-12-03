<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;
use App\V2\Domains\Publishing\Services\PublishingHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The audit trail for a publishing request.
 *
 * Staff may edit a v2 request at any status, so this is the control on those
 * edits: not what they are stopped from doing, but the record of what they did.
 */
class PublishingHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
    }

    private function makeProfile(User $user): Profile
    {
        $profile = new Profile([
            'firstname' => 'A', 'lastname' => 'B', 'phone' => '1', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S', 'zip' => '1',
            'bankname' => 'B', 'bankbranch' => 'B', 'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    private function staff(array $slugs): User
    {
        $user = User::factory()->create();
        $this->makeProfile($user);

        $role = Role::firstOrCreate(['name' => 'R '.implode('-', $slugs)], ['description' => 't']);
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

    private function request(int $profileId): Publishing
    {
        return Publishing::create([
            'profileid' => $profileId, 'title' => 'Song', 'language' => 'id',
            'status' => 'draft', 'source' => 'manual_entry',
        ]);
    }

    public function test_an_entry_records_the_actor(): void
    {
        $actor = $this->staff(['edit-publishing']);
        $owner = $this->makeProfile(User::factory()->create());
        $request = $this->request($owner->id);

        $this->actingAs($actor);
        app(PublishingHistoryService::class)->record($request, 'adminEdit', 'Request edited by admin');

        $entry = PublishingHistory::where('publishing_id', $request->id)->first();

        $this->assertNotNull($entry);
        $this->assertSame('adminEdit', $entry->action);
        $this->assertSame('waiting', $entry->type);
        $this->assertSame($actor->id, (int) $entry->user_id);
    }

    /** The nightly expiry job runs with no authenticated user. */
    public function test_an_entry_survives_an_unauthenticated_actor(): void
    {
        $owner = $this->makeProfile(User::factory()->create());
        $request = $this->request($owner->id);

        app(PublishingHistoryService::class)->record($request, 'signingClosed', 'Round expired', 'rejected');

        $entry = PublishingHistory::where('publishing_id', $request->id)->first();

        $this->assertNotNull($entry);
        $this->assertNull($entry->user_id);
        $this->assertSame('rejected', $entry->type);
    }

    /**
     * publishing_id is deliberately not a foreign key: the case this table exists
     * for is a request that someone later deletes.
     */
    public function test_the_trail_outlives_the_request(): void
    {
        $owner = $this->makeProfile(User::factory()->create());
        $request = $this->request($owner->id);
        $id = $request->id;

        app(PublishingHistoryService::class)->record($request, 'adminEdit', 'Request edited by admin');

        $request->delete();

        $this->assertSame(
            1,
            PublishingHistory::where('publishing_id', $id)->count(),
            'deleting a request must not erase the record of what staff did to it',
        );
    }

    public function test_the_newest_entry_comes_first(): void
    {
        $owner = $this->makeProfile(User::factory()->create());
        $request = $this->request($owner->id);
        $history = app(PublishingHistoryService::class);

        $history->record($request, 'submit', 'Request submitted by user');
        $history->record($request, 'adminApprove', 'Request approved by admin', 'accepted');

        $this->assertSame('adminApprove', $request->fresh()->histories->first()->action);
    }
}
