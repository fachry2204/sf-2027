<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A request cannot be reassigned once it exists.
 *
 * Ownership decides which split sheets, tracks and releases are reachable and
 * which roster is valid. Moving a request would invalidate all of them at once
 * with no path back, so the owner is read from the record rather than from the
 * payload, and the picker renders read-only.
 */
class AdminOwnerLockTest extends TestCase
{
    use RefreshDatabase;

    private int $isrcSeq = 0;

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

    private ?User $admin = null;

    /** Memoised: a fixed email means a second call collides on users_email_unique. */
    private function admin(): User
    {
        if ($this->admin) {
            return $this->admin;
        }

        $admin = User::factory()->create(['email' => 'staff@example.com']);
        $role = Role::create(['name' => 'Admin '.uniqid(), 'description' => 'Admin']);
        foreach (['view-publishing', 'create-publishing', 'edit-publishing', 'view-users', 'view-releases'] as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->attach($permission->id);
        }
        $admin->roles()->attach($role->id);
        $this->createProfile($admin);

        return $this->admin = $admin->fresh();
    }

    private function asAdmin()
    {
        session()->start();

        return $this->actingAs($this->admin())
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    private function draft(int $profileId, array $overrides = []): array
    {
        return array_merge([
            'profileid' => $profileId,
            'status' => 'draft',
            'source' => 'manual_entry',
            'title' => 'Owner Locked',
            'isrc' => 'IDAAA26'.str_pad((string) ++$this->isrcSeq, 5, '0', STR_PAD_LEFT),
        ], $overrides);
    }

    /* ------------------------------------------------------------------ */

    public function test_create_requires_a_profileid(): void
    {
        $this->asAdmin()
            ->postJson('/v2/session/admin/publishing', [
                'status' => 'draft',
                'source' => 'manual_entry',
                'title' => 'No Owner',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['profileid']);
    }

    public function test_update_ignores_a_supplied_profileid(): void
    {
        $ownerA = User::factory()->create(['email' => 'a@example.com']);
        $ownerB = User::factory()->create(['email' => 'b@example.com']);
        $profileA = $this->createProfile($ownerA);
        $profileB = $this->createProfile($ownerB);

        $id = $this->asAdmin()
            ->postJson('/v2/session/admin/publishing', $this->draft($profileA->id))
            ->assertOk()->json('id');

        // Even sent explicitly, the new owner is discarded.
        $this->asAdmin()
            ->putJson("/v2/session/admin/publishing/{$id}", $this->draft($profileB->id, [
                'title' => 'Still A',
                'isrc' => Publishing::findOrFail($id)->isrc,
            ]))
            ->assertOk();

        $this->assertSame(
            $profileA->id,
            (int) Publishing::findOrFail($id)->profileid,
            'The owner must come from the record, never the payload.',
        );
    }

    public function test_editing_a_deleted_request_is_a_clean_not_found(): void
    {
        // findOrFail in ownerProfileId() means the 404 comes from the record
        // lookup, not from a profile-0 resolution thrown inside validation.
        $this->asAdmin()
            ->putJson('/v2/session/admin/publishing/999999', ['status' => 'draft'])
            ->assertStatus(404);
    }

    public function test_the_edit_page_mounts_with_the_record_id(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        $id = $this->asAdmin()
            ->postJson('/v2/session/admin/publishing', $this->draft($profile->id))
            ->assertOk()->json('id');

        $this->flushHeaders();

        // data-id drives ownerLocked on the client: present means edit mode.
        $this->actingAs($this->admin())
            ->get(route('v2.admin.publishing.edit', $id))
            ->assertOk()
            ->assertSee('data-app="publishing-admin"', false)
            ->assertSee('data-id="'.$id.'"', false);
    }


    /**
     * Laravel runs after() callbacks even when earlier rules failed, so the
     * owner-first check used to resolve profile 0 here and turn a 422 into a 404.
     */
    public function test_create_without_a_profileid_is_422_even_above_draft(): void
    {
        $this->asAdmin()
            ->postJson('/v2/session/admin/publishing', [
                'status' => 'pending',
                'source' => 'manual_entry',
                'title' => 'No Owner',
                'songwriters' => [
                    ['name' => 'W', 'email' => 'w@example.com', 'phone' => '1', 'role' => 'author', 'share' => 100],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['profileid']);
    }

    public function test_create_with_an_unknown_profileid_is_422(): void
    {
        $this->asAdmin()
            ->postJson('/v2/session/admin/publishing', $this->draft(999999, ['status' => 'pending']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['profileid']);
    }
}
