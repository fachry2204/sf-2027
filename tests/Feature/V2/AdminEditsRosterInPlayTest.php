<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\File;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Notifications\Admin\Publishing\Completed as AdminCompletedNotification;
use App\Notifications\Admin\Publishing\Submission as AdminSubmissionNotification;
use App\Notifications\Customer\Publishing\Completed as CustomerCompletedNotification;
use App\Services\FileService;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Notifications\GuestSigning;
use App\V2\Domains\Publishing\Notifications\SplitSheetAmended;
use App\V2\Domains\Publishing\Notifications\SplitSheetRemoved;
use App\V2\Domains\Publishing\Services\SigningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Staff edit the roster that is authoritative at that moment.
 *
 * Reading already did this — serializePublishing falls back to the current
 * round's signees once submit() clears the draft JSON. Writing did not, so the
 * form showed one list and saved to another.
 */
class AdminEditsRosterInPlayTest extends TestCase
{
    use RefreshDatabase;

    private int $isrcSeq = 0;
    private ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
        Storage::fake('files');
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

    private function asJson(User $user)
    {
        session()->start();

        return $this->actingAs($user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest');
    }

    private function payload(User $owner, array $overrides = []): array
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
                ['name' => $owner->full_name, 'email' => $owner->email, 'phone' => '0800', 'role' => 'author_composer', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ], $overrides);
    }

    /** A submitted request: an open round, the owner accepted, the co-writer pending. */
    private function pendingRequest(User $owner): Publishing
    {
        $id = $this->asJson($owner)
            ->postJson('/v2/session/publishing', $this->payload($owner))
            ->assertStatus(200)->json('id');

        return Publishing::findOrFail($id);
    }

    /** The admin save, carrying an edited roster. */
    private function adminSave(Publishing $publishing, array $songwriters, array $overrides = [])
    {
        $owner = Profile::with('user')->findOrFail($publishing->profileid)->user;

        return $this->asJson($this->admin())->putJson(
            "/v2/session/admin/publishing/{$publishing->id}",
            $this->payload($owner, array_merge([
                'status' => $publishing->status,
                'isrc' => $publishing->isrc,
                'songwriters' => $songwriters,
            ], $overrides)),
        );
    }

    private function roster(Publishing $publishing, array $shares): array
    {
        $owner = Profile::with('user')->findOrFail($publishing->profileid)->user;

        return [
            ['name' => $owner->full_name, 'email' => $owner->email, 'phone' => '0800', 'role' => 'author_composer', 'share' => $shares[0]],
            ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => $shares[1]],
        ];
    }

    /* ------------------------------------------------------------------ */

    public function test_editing_a_pending_request_writes_the_signees(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $this->adminSave($publishing, $this->roster($publishing, [70, 30]))->assertOk();

        $shares = $publishing->fresh()->signees->pluck('share', 'email')
            ->map(fn ($s) => (float) $s)->all();

        $this->assertSame(70.0, $shares['owner@example.com']);
        $this->assertSame(30.0, $shares['co@example.com']);
    }

    /** The latent bug: submit() clears this column and the form reads the signees. */
    public function test_the_songwriters_column_stays_empty_in_flight(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $this->assertNull($publishing->songwriters, 'submit() clears it.');

        $this->adminSave($publishing, $this->roster($publishing, [60, 40]))->assertOk();

        $this->assertNull(
            $publishing->fresh()->songwriters,
            'Repopulating it would freeze the form at this save while signing continued.',
        );
    }

    public function test_a_new_name_joins_as_a_pending_signee(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $roster = $this->roster($publishing, [50, 30]);
        $roster[] = ['name' => 'Third Writer', 'email' => 'third@example.com', 'phone' => '0802', 'role' => 'composer', 'share' => 20];

        $this->adminSave($publishing, $roster)->assertOk();

        $added = $publishing->fresh()->signees->firstWhere('email', 'third@example.com');

        $this->assertNotNull($added);
        $this->assertSame('pending', $added->status);
        $this->assertNotEmpty($added->token, 'They need a signing link of their own.');
    }

    /** #G1 — this used to throw for every real user while passing here. */
    public function test_a_dropped_name_is_removed(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $this->assertCount(2, $publishing->signees);

        $roster = $this->roster($publishing, [100, 0]);
        array_pop($roster);

        $this->adminSave($publishing, $roster)->assertOk();

        $remaining = $publishing->fresh()->signees;
        $this->assertCount(1, $remaining);
        $this->assertSame('owner@example.com', $remaining->first()->email);
    }

    /** #I1 — a morph has no FK, so nothing cascades the file. */
    public function test_a_removed_signees_signature_file_is_deleted(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $coWriter = $publishing->signees->firstWhere('email', 'co@example.com');
        FileService::store(
            UploadedFile::fake()->image('signature.png'),
            $coWriter,
            $profile,
            'signature',
            'files',
        );

        $fileId = $coWriter->fresh()->signature->id;
        $this->assertNotNull($fileId);

        $roster = $this->roster($publishing, [100, 0]);
        array_pop($roster);

        $this->adminSave($publishing, $roster)->assertOk();

        $this->assertNull(File::find($fileId), 'The signature image must not be orphaned.');
    }

    /** #G1 — only provable because the console exemption is gone. */
    public function test_a_naked_signee_delete_is_still_refused(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $signee = $publishing->signees->first();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Signee records cannot be deleted directly');

        $signee->delete();
    }

    /** #G2 — the payload's status picks the tier, the record's picks this path. */
    public function test_an_empty_roster_is_refused(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $this->adminSave($publishing, [], ['status' => 'draft'])
            ->assertStatus(422);

        $this->assertCount(2, $publishing->fresh()->signees, 'Nobody may be deleted by this.');
    }

    public function test_a_signed_signee_is_stamped_when_terms_change(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $coWriter = $publishing->signees->firstWhere('email', 'co@example.com');
        app(SigningService::class)->approve($coWriter, true);

        // 50 -> 30 is a change to what they agreed to.
        $this->adminSave($publishing->fresh(), $this->roster($publishing, [70, 30]), [
            'status' => $publishing->fresh()->status,
        ])->assertOk();

        $this->assertNotNull(
            $coWriter->fresh()->edited_after_signing_at,
            'They signed for 50% and now hold 30%; the evidence must be able to say so.',
        );
        $this->assertSame(30.0, (float) $coWriter->fresh()->share);
    }

    public function test_an_administrative_change_does_not_stamp(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $coWriter = $publishing->signees->firstWhere('email', 'co@example.com');
        app(SigningService::class)->approve($coWriter, true);

        $roster = $this->roster($publishing->fresh(), [50, 50]);
        $roster[1]['phone'] = '0899999999';
        $roster[1]['publisher'] = 'New Publisher';

        $this->adminSave($publishing->fresh(), $roster, ['status' => $publishing->fresh()->status])
            ->assertOk();

        $this->assertNull(
            $coWriter->fresh()->edited_after_signing_at,
            'A phone number is not what they agreed to.',
        );
        $this->assertSame('New Publisher', $coWriter->fresh()->publisher);
    }

    public function test_an_unsigned_signee_is_never_stamped(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $coWriter = $publishing->signees->firstWhere('email', 'co@example.com');
        $this->assertSame('pending', $coWriter->status);

        $this->adminSave($publishing, $this->roster($publishing, [70, 30]))->assertOk();

        $this->assertNull($coWriter->fresh()->edited_after_signing_at);
    }

    /**
     * The fake is RESET after the submission so the baseline is genuinely zero.
     *
     * Counting sentNotifications() before and after does not work: it is keyed by
     * notifiable, so more notifications to the same people leave the count
     * unchanged. That version of this test could not fail, and it hid a real
     * one — notifySubmitted() keys off the record's status, which is pending or
     * review for as long as a round is in flight, so every staff roster edit
     * re-announced the submission.
     */
    /**
     * The submission is not re-announced and nobody is re-invited.
     *
     * This test used to assert that a staff roster edit sent NOTHING, which was
     * the decision at the time. That decision is reversed: the songwriters are
     * now told their split moved. What it was actually guarding has not changed
     * and is still asserted here — the admins must not hear about the
     * submission twice, and a signee who already holds a live link must not be
     * sent another one.
     */
    public function test_the_submission_is_not_re_announced_and_nobody_is_re_invited(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        Notification::fake();

        $this->adminSave($publishing, $this->roster($publishing, [70, 30]))->assertOk();

        Notification::assertNotSentTo($this->admin(), AdminSubmissionNotification::class);
        Notification::assertNotSentTo(
            (new AnonymousNotifiable)->route('mail', 'co@example.com'),
            GuestSigning::class,
        );
    }

    public function test_a_review_edit_does_not_re_announce_completion(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        app(SigningService::class)->approve(
            $publishing->signees->firstWhere('email', 'co@example.com'),
            true,
        );
        $this->assertSame('review', $publishing->fresh()->status);

        Notification::fake();

        $this->adminSave($publishing->fresh(), $this->roster($publishing, [80, 20]), ['status' => 'review'])
            ->assertOk();

        // The amendment notice is expected here; the completion announcements
        // are what must not fire again.
        Notification::assertNotSentTo($this->admin(), AdminCompletedNotification::class);
        Notification::assertNotSentTo($owner, CustomerCompletedNotification::class);
    }

    /* ---- the roster in play is no longer edited silently -------------- */

    /**
     * The addresses that actually received this notification.
     *
     * AnonymousNotifiable::getKey() returns NULL, so the fake files every
     * on-demand recipient under one key: assertSentTo((new AnonymousNotifiable)
     * ->route('mail', 'a@x'), Foo::class) passes when Foo went to b@x and never
     * to a@x. Every assertion about WHO was told has to read the routes off the
     * recorded notifiable instead.
     *
     * @return array<int, string>
     */
    private function mailedTo(string $notification): array
    {
        $seen = [];

        Notification::sent(
            new AnonymousNotifiable,
            $notification,
            function ($sent, $channels, $notifiable) use (&$seen) {
                $seen[] = $notifiable->routes['mail'] ?? null;

                return true;
            },
        );

        return array_values(array_filter($seen));
    }

    public function test_an_open_round_edit_tells_every_existing_signee(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        Notification::fake();

        $this->adminSave($publishing, $this->roster($publishing, [70, 30]))->assertOk();

        $this->assertContains('co@example.com', $this->mailedTo(SplitSheetAmended::class));
        // The owner is a songwriter here and holds an account, so they are
        // notified as a User and the ordinary assertion reaches them.
        Notification::assertSentTo($owner, SplitSheetAmended::class);
    }

    public function test_a_review_round_edit_tells_every_signee_too(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        app(SigningService::class)->approve(
            $publishing->signees->firstWhere('email', 'co@example.com'),
            true,
        );
        $this->assertSame('review', $publishing->fresh()->status);

        Notification::fake();

        $this->adminSave($publishing->fresh(), $this->roster($publishing, [80, 20]), ['status' => 'review'])
            ->assertOk();

        $this->assertContains('co@example.com', $this->mailedTo(SplitSheetAmended::class));
    }

    /**
     * Someone added mid-round needs a signing link, not a notice about a roster
     * they have never seen. Before this, replaceRoster() gave them a live token
     * and sent nothing, so an open round could not complete until an admin
     * noticed and pressed Resend.
     */
    public function test_a_mid_round_addition_is_invited_not_told_about_an_amendment(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        Notification::fake();

        $roster = $this->roster($publishing, [50, 30]);
        $roster[] = ['name' => 'Third Writer', 'email' => 'third@example.com', 'phone' => '0802', 'role' => 'author', 'share' => 20];

        $this->adminSave($publishing, $roster)->assertOk();

        $this->assertContains('third@example.com', $this->mailedTo(GuestSigning::class));
        $this->assertNotContains('third@example.com', $this->mailedTo(SplitSheetAmended::class));
        // The people already on the roster still hear about the change.
        $this->assertContains('co@example.com', $this->mailedTo(SplitSheetAmended::class));
    }

    public function test_a_dropped_signee_is_told_they_are_off_the_sheet(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        Notification::fake();

        // The co-writer disappears from the payload entirely.
        $this->adminSave($publishing, [
            ['name' => $owner->full_name, 'email' => $owner->email, 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
        ])->assertOk();

        $this->assertContains('co@example.com', $this->mailedTo(SplitSheetRemoved::class));
        $this->assertNotContains('co@example.com', $this->mailedTo(SplitSheetAmended::class));
    }

    public function test_a_save_that_does_not_touch_the_roster_tells_nobody(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        Notification::fake();

        // The same roster the submission created (50/50), re-sent unchanged.
        $this->adminSave($publishing, $this->roster($publishing, [50, 50]))->assertOk();

        $this->assertSame([], $this->mailedTo(SplitSheetAmended::class));
        Notification::assertNotSentTo($owner, SplitSheetAmended::class);
    }

    /** The in-flight branch is staff-only, so a customer save cannot reach it. */
    public function test_a_customer_save_sends_no_amendment_notice(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $this->pendingRequest($owner);

        $this->assertSame([], $this->mailedTo(SplitSheetAmended::class));
    }

    public function test_a_customer_submission_still_notifies(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);

        $this->pendingRequest($owner);

        // The gate is on whether a submission HAPPENED, not on who called — a
        // real submission must still announce itself.
        $this->assertNotEmpty(Notification::sentNotifications());
    }

    public function test_the_edit_is_in_the_history_with_before_and_after(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $this->adminSave($publishing, $this->roster($publishing, [70, 30]))->assertOk();

        $entry = PublishingHistory::where('action', 'adminEditRoster')->sole();

        $this->assertStringContainsString('Co Writer 50%', $entry->message);
        $this->assertStringContainsString('Co Writer 30%', $entry->message);
        $this->assertSame($this->admin()->id, (int) $entry->user_id);
    }

    public function test_a_draft_still_writes_the_json_column(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($owner);

        $id = $this->asJson($this->admin())->postJson('/v2/session/admin/publishing', $this->payload($owner, [
            'profileid' => $profile->id,
            'status' => 'draft',
        ]))->assertOk()->json('id');

        $this->assertNotNull(
            Publishing::findOrFail($id)->songwriters,
            'Nothing is in flight, so the roster belongs on the request.',
        );
    }

    public function test_a_customer_cannot_reach_this_path(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $before = $publishing->signees->pluck('share', 'email')->map(fn ($s) => (float) $s)->all();

        // EDITABLE excludes pending, so the customer is refused before any of
        // this is reached — and the branch is admin-scoped besides. The customer
        // controller now maps InvalidRequestStatusException to a 422 rather than
        // the generic 500 it used to fall through to.
        $response = $this->asJson($owner)
            ->putJson("/v2/session/publishing/{$publishing->id}", $this->payload($owner));

        $this->assertGreaterThanOrEqual(400, $response->status());

        $this->assertSame(
            $before,
            $publishing->fresh()->signees->pluck('share', 'email')->map(fn ($s) => (float) $s)->all(),
            'A customer must not reach the signee-writing path.',
        );
    }

    public function test_review_behaves_the_same_as_pending(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $publishing = $this->pendingRequest($owner);

        $coWriter = $publishing->signees->firstWhere('email', 'co@example.com');
        app(SigningService::class)->approve($coWriter, true);

        $this->assertSame('review', $publishing->fresh()->status);

        $this->adminSave($publishing->fresh(), $this->roster($publishing, [80, 20]), ['status' => 'review'])
            ->assertOk();

        $this->assertSame(
            20.0,
            (float) $publishing->fresh()->signees->firstWhere('email', 'co@example.com')->share,
        );
    }

}
