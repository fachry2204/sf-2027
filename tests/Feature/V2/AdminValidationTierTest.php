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
 * Staff saves are held to the customer's rules, judged through the OWNER.
 *
 * Draft stays permissive so a partial correction can be parked. Above it the
 * full rule set applies — and the owner-first check is the trap: it reads "you
 * must be one of the songwriters", and staff never are. Judged as themselves,
 * every staff save above draft would fail.
 */
class AdminValidationTierTest extends TestCase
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
        foreach (['view-publishing', 'create-publishing', 'edit-publishing', 'manage-publishing-status'] as $slug) {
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

    private function full(User $owner, int $profileId, array $overrides = []): array
    {
        return array_merge([
            'profileid' => $profileId,
            'status' => 'pending',
            'source' => 'manual_entry',
            'title' => 'Manual Song',
            'language' => 'id',
            'isrc' => 'IDAAA26'.str_pad((string) ++$this->isrcSeq, 5, '0', STR_PAD_LEFT),
            'sample' => 'https://example.com/sample.mp3',
            'genre' => 1,
            'duration_minute' => 3,
            'duration_second' => 45,
            'primaryartists' => [['name' => 'Artist One', 'social' => 'https://instagram.com/a1']],
            'accept_terms' => 'on',
            'songwriters' => [
                ['name' => $owner->full_name, 'email' => $owner->email, 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
            ],
        ], $overrides);
    }

    /* ------------------------------------------------------------------ */

    public function test_draft_accepts_a_partial_record(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        $this->asAdmin()->postJson('/v2/session/admin/publishing', [
            'profileid' => $profile->id,
            'status' => 'draft',
            'source' => 'manual_entry',
            'title' => 'Half Filled',
        ])->assertOk();
    }

    public function test_pending_requires_the_full_rule_set(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        $this->asAdmin()->postJson('/v2/session/admin/publishing', [
            'profileid' => $profile->id,
            'status' => 'pending',
            'source' => 'manual_entry',
            'title' => 'Half Filled',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['sample', 'songwriters']);
    }

    public function test_shares_must_total_100_above_draft(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        $this->asAdmin()->postJson('/v2/session/admin/publishing', $this->full($owner, $profile->id, [
            'songwriters' => [
                ['name' => $owner->full_name, 'email' => $owner->email, 'phone' => '0800', 'role' => 'author', 'share' => 99],
            ],
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['songwriters']);
    }

    /**
     * The trap. The parent's rule asks whether the subject is listed; staff are
     * never songwriters, so judged as themselves this would reject every save.
     */
    public function test_the_owner_not_the_admin_must_be_a_songwriter(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        // The OWNER listed: accepted.
        $this->asAdmin()
            ->postJson('/v2/session/admin/publishing', $this->full($owner, $profile->id))
            ->assertOk();

        // The ADMIN listed instead of the owner: refused.
        $this->asAdmin()->postJson('/v2/session/admin/publishing', $this->full($owner, $profile->id, [
            'songwriters' => [
                ['name' => 'Staff Member', 'email' => 'staff@example.com', 'phone' => '0800', 'role' => 'author', 'share' => 100],
            ],
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['songwriters']);
    }

    public function test_a_completed_request_can_be_re_saved_as_completed(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        $id = $this->asAdmin()
            ->postJson('/v2/session/admin/publishing', $this->full($owner, $profile->id))
            ->assertOk()->json('id');

        Publishing::findOrFail($id)->forceFill(['status' => 'completed'])->save();

        // `completed` is not settable, but re-sending the current value is a no-op
        // rather than an attempt to move there — otherwise a completed request
        // could never be corrected.
        $this->asAdmin()
            ->putJson("/v2/session/admin/publishing/{$id}", $this->full($owner, $profile->id, [
                'status' => 'completed',
                'isrc' => Publishing::findOrFail($id)->isrc,
            ]))
            ->assertOk();
    }

    public function test_an_unsettable_status_is_still_refused(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        $this->asAdmin()->postJson('/v2/session/admin/publishing', $this->full($owner, $profile->id, [
            'status' => 'completed',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }
}
