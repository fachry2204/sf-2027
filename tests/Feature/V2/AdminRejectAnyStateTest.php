<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\SigningRound;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Services\SigningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\V2\Concerns\CompletesPublishingReview;
use Tests\TestCase;

/**
 * Reject at any state except completed.
 *
 * Widened from review-only. This is also the only action that releases a split
 * sheet held by an open signing round, which is what makes a mid-flight
 * amendment possible: reject, amend, then start signing again.
 */
class AdminRejectAnyStateTest extends TestCase
{
    use CompletesPublishingReview;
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

    private function actingAsUser(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    private function actingAsAdmin(array $slugs = ['view-publishing', 'manage-publishing-status'])
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'Admin '.uniqid(), 'description' => 'Admin']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->attach($permission->id);
        }
        $admin->roles()->attach($role->id);

        $this->flushHeaders();

        return $this->actingAs($admin);
    }

    private function makeSheet(int $profileId, array $overrides = []): SplitSheet
    {
        return SplitSheet::create(array_merge([
            'profileid' => $profileId, 'title' => 'A Split',
            'internal_number' => 'SS-001', 'state' => 'ready',
        ], $overrides));
    }

    private function addMember(SplitSheet $sheet, string $email, array $overrides = []): Member
    {
        return Member::create(array_merge([
            'split_sheet_id' => $sheet->id, 'name' => 'Member',
            'role' => 'author', 'share' => 100, 'email' => $email,
        ], $overrides));
    }

    private function payload(User $user, array $overrides = []): array
    {
        return array_merge([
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
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ], $overrides);
    }

    /** Submitted and awaiting signatures: an OPEN round, one pending signee. */
    private function pendingRequest(User $user, ?SplitSheet $sheet = null): Publishing
    {
        $id = $this->postJson('/v2/session/publishing', $this->payload($user, $sheet ? ['split_sheet_id' => $sheet->id] : []))
            ->assertStatus(200)->json('id');

        return Publishing::findOrFail($id);
    }

    /** Fully signed: a COMPLETED round, the request under review. */
    private function signedRequest(User $user, ?SplitSheet $sheet = null): Publishing
    {
        $publishing = $this->pendingRequest($user, $sheet);
        $coWriter = $publishing->signees()->where('email', 'co@example.com')->sole();
        app(SigningService::class)->approve($coWriter, true);

        return $publishing->refresh();
    }

    private function reject(Publishing $publishing, string $reason = 'Shares are wrong')
    {
        return $this->actingAsAdmin()
            ->put(route('v2.admin.publishing.reject', $publishing->id), ['reason' => $reason]);
    }

    /* ------------------------------------------------------------------ */

    public function test_a_draft_can_be_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        $id = $this->postJson('/v2/session/publishing', $this->payload($user, ['status' => 'draft']))
            ->assertStatus(200)->json('id');
        $publishing = Publishing::findOrFail($id);

        // A draft has no signing round at all — the old guard required one.
        $this->assertNull($publishing->currentRound);

        $this->reject($publishing)->assertSessionHasNoErrors();

        $this->assertSame('rejected', $publishing->fresh()->status);
    }

    public function test_a_pending_request_with_an_open_round_can_be_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);

        $this->assertSame('open', $publishing->currentRound->status);

        $this->reject($publishing)->assertSessionHasNoErrors();

        $publishing->refresh();
        $this->assertSame('rejected', $publishing->status);
        $this->assertSame('admin_rejected', $publishing->currentRound->status);
    }

    public function test_rejecting_an_open_round_cancels_pending_signees(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);

        $coWriter = $publishing->signees()->where('email', 'co@example.com')->sole();
        $this->assertSame('pending', $coWriter->status);

        $this->reject($publishing)->assertSessionHasNoErrors();

        // Their signing link must stop resolving: without this a songwriter could
        // still open it and sign a request that was already rejected.
        $this->assertSame('cancelled', $coWriter->fresh()->status);
    }

    public function test_rejecting_releases_the_split_sheet_lock(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, 'owner@example.com', ['name' => $user->full_name]);
        $publishing = $this->pendingRequest($user, $sheet);

        $this->assertNotNull($sheet->fresh()->lock_reason);

        $this->reject($publishing)->assertSessionHasNoErrors();

        $this->assertNull($sheet->fresh()->lock_reason);
    }

    public function test_the_released_sheet_can_then_be_amended(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, 'owner@example.com', ['name' => $user->full_name, 'share' => 100]);
        $publishing = $this->pendingRequest($user, $sheet);

        // Blocked while the round holds it.
        $amend = fn () => $this->actingAsAdmin(['view-publishing', 'edit-publishing'])->putJson(
            "/v2/session/admin/publishing/split-sheets/{$sheet->id}",
            [
                'profileid' => $profile->id,
                'reason' => 'Correcting the split before signing resumes.',
                'members' => [['name' => 'Owner', 'email' => 'owner@example.com', 'role' => 'author', 'share' => 60]],
            ],
        );

        $amend()->assertStatus(422);

        $this->reject($publishing)->assertSessionHasNoErrors();

        // …and allowed once rejection has released it. This is the whole escape
        // hatch: reject, amend, then start signing again.
        $amend()->assertOk();

        $this->assertSame(60.0, (float) $sheet->fresh()->members->sole()->share);
        $this->assertSame('rejected', $publishing->fresh()->status);
    }

    public function test_an_established_sheet_keeps_its_lock_state(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, 'owner@example.com', ['name' => $user->full_name]);

        // Submit takes the lock; a sheet already locked would be refused outright.
        $publishing = $this->pendingRequest($user, $sheet);
        $this->assertNotNull($sheet->fresh()->lock_reason);

        // It then becomes established by some other route before this rejection.
        $sheet->forceFill(['state' => 'established'])->save();

        $this->reject($publishing)->assertSessionHasNoErrors();

        // The `state != established` guard still holds.
        $this->assertNotNull($sheet->fresh()->lock_reason);
    }

    public function test_a_review_request_can_still_be_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $this->assertSame('review', $publishing->status);

        $this->reject($publishing)->assertSessionHasNoErrors();

        $publishing->refresh();
        $this->assertSame('rejected', $publishing->status);
        // completed -> admin_rejected is a genuine transition, not an overwrite.
        $this->assertSame('admin_rejected', $publishing->currentRound->status);
    }

    public function test_a_completed_request_cannot_be_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);
        // review -> completed needs a publisher code (PublishingObserver).
        $publishing->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $this->reject($publishing)->assertSessionHasErrors('status');

        $this->assertSame('completed', $publishing->fresh()->status);
    }

    public function test_approve_still_requires_review(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);

        // Approving a half-signed request would establish a split nobody agreed to.
        $this->actingAsAdmin()
            ->put(...$this->completion($publishing->id))
            ->assertSessionHasErrors('status');

        $this->assertSame('pending', $publishing->fresh()->status);
    }

    public function test_a_closed_round_keeps_its_own_outcome(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);

        // The nightly job expires the round; the request lapses.
        app(SigningService::class)->close($publishing, 'expired');
        $publishing->refresh();
        $this->assertSame('expired', $publishing->currentRound->status);

        $this->reject($publishing)->assertSessionHasNoErrors();

        // The round still says it lapsed. Overwriting that with admin_rejected
        // would rewrite audit data with a later, unrelated action.
        $this->assertSame('expired', $publishing->fresh()->currentRound->status);
        $this->assertSame('rejected', $publishing->fresh()->status);
    }

    public function test_re_rejecting_updates_the_reason_without_re_notifying(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->pendingRequest($user);

        $this->reject($publishing, 'First reason given')->assertSessionHasNoErrors();
        $sent = count(Notification::sentNotifications());

        $this->reject($publishing, 'Corrected reason given')->assertSessionHasNoErrors();

        $this->assertSame('Corrected reason given', $publishing->fresh()->reason);
        // Telling everyone a second time that it was refused would be noise.
        $this->assertSame($sent, count(Notification::sentNotifications()));
    }
}
