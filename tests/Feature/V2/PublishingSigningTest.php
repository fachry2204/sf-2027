<?php

namespace Tests\Feature\V2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use App\Jobs\Publishing\InvalidateExpiredRequest;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Services\SigningService;
use App\V2\Domains\Publishing\Services\SplitSheetService;
use App\Models\File;

class PublishingSigningTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 dark gray GIF — the same fixture the v1 signing test uses. */
    private const MOCK_SIGNATURE = 'data:image/gif;base64,R0lGODlhAQABAIAAAAUEBAAAACwAAAAAAQABAAACAkQBADs=';

    /** A profile may hold only one live request per ISRC: each payload call needs its own. */
    private int $isrcSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
    }

    private function createProfile(User $user): \App\Models\User\Profile
    {
        $profile = new \App\Models\User\Profile([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1,
            // The v1 customer-area blade routes (e.g. publishing.destroy) gate on
            // this via CustomerVerified; the default 'pending' redirects away.
            'status' => 'verified',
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

    private function makeSheet(int $profileId, array $overrides = []): SplitSheet
    {
        return SplitSheet::create(array_merge([
            'profileid' => $profileId,
            'title' => 'A Split',
            'internal_number' => 'SS-001',
            'state' => 'ready',
        ], $overrides));
    }

    private function addMember(SplitSheet $sheet, string $email, array $overrides = []): Member
    {
        return Member::create(array_merge([
            'split_sheet_id' => $sheet->id,
            'name' => 'Member',
            'role' => 'author',
            'share' => 100,
            'email' => $email,
        ], $overrides));
    }

    private function manualPayload(User $user, array $overrides = []): array
    {
        return array_merge([
            'status' => 'pending',
            'source' => 'manual_entry',
            'title' => 'Manual Song',
            'language' => 'id',
            'isrc' => 'IDAAA26' . str_pad((string) ++$this->isrcSeq, 5, '0', STR_PAD_LEFT),
            'sample' => 'https://example.com/sample.mp3',
            'genre' => 1,
            'duration_minute' => 3,
            'duration_second' => 45,
            'primaryartists' => [['name' => 'Artist One', 'social' => 'https://instagram.com/a1']],
            'accept_terms' => 'on',
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
            ],
        ], $overrides);
    }

    /** Submits, as $user, a request against $sheet (or a new split) with two songwriters. Returns [publishing, coWriterSignee]. */
    private function submitTwoWriterRequest(User $user, ?SplitSheet $sheet = null, array $overrides = []): array
    {
        $payload = $this->manualPayload($user, array_merge([
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ], $sheet ? ['split_sheet_id' => $sheet->id] : [], $overrides));

        $id = $this->postJson('/v2/session/publishing', $payload)->json('id');
        $publishing = Publishing::findOrFail($id);
        // The other signee — not the owner (auto-accepted), whatever email overrides used.
        $coWriter = $publishing->signees()->where('email', '!=', $user->email)->sole();

        return [$publishing, $coWriter];
    }

    public function test_last_signature_moves_to_review_and_keeps_sheet_locked(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id);
        [$publishing, $coWriter] = $this->submitTwoWriterRequest($user, $sheet);

        // SigningService directly: the signature upload's image processing needs
        // the GD extension, which is unrelated to what this test checks.
        app(SigningService::class)->approve($coWriter, true);

        $this->assertSame('review', $publishing->refresh()->status);
        $this->assertSame('completed', $publishing->currentRound->status);

        $sheet->refresh();
        $this->assertSame('ready', $sheet->state);
        $this->assertNotNull($sheet->lock_reason);
        $this->assertCount(0, $sheet->members);
    }

    public function test_last_signature_does_not_create_sheet_for_new_split(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        [$publishing, $coWriter] = $this->submitTwoWriterRequest($user);
        app(SigningService::class)->approve($coWriter, true);

        $publishing->refresh();
        $this->assertSame('review', $publishing->status);
        $this->assertNull($publishing->split_sheet_id);
        $this->assertNull($publishing->track_id); // manual entry: no track
    }

    public function test_rejection_rejects_request_and_unlocks_sheet_without_changes(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, 'existing@example.com', ['name' => 'Pre-existing Member']);
        [$publishing, $coWriter] = $this->submitTwoWriterRequest($user, $sheet);

        $this->post("/v2/sign/publishing/{$coWriter->token}/reject", [
            'reason' => 'Disagree with the split',
        ])->assertSessionDoesntHaveErrors();

        $publishing->refresh();
        $this->assertSame('rejected', $publishing->status);

        $round = $publishing->currentRound;
        $this->assertSame('rejected', $round->status);
        $this->assertSame($coWriter->id, $round->rejected_by_signee_id);

        $sheet->refresh();
        $this->assertNull($sheet->lock_reason);
        $this->assertSame('ready', $sheet->state);
        // Untouched: still only the pre-existing member, never overwritten by the rejected roster.
        $this->assertCount(1, $sheet->members);
        $this->assertSame('existing@example.com', $sheet->members->first()->email);
    }

    public function test_resubmit_opens_next_round_and_keeps_history(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        [$publishing, $coWriter] = $this->submitTwoWriterRequest($user);
        $oldSigneeIds = $publishing->rounds()->first()->signees()->pluck('id')->all();

        $this->post("/v2/sign/publishing/{$coWriter->token}/reject", ['reason' => 'No'])
            ->assertSessionDoesntHaveErrors();
        $publishing->refresh();
        $this->assertSame('rejected', $publishing->status);

        // Revise (back to draft) and resubmit.
        $this->putJson("/v2/session/publishing/{$publishing->id}", $this->manualPayload($user, [
            'status' => 'draft',
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ]))->assertStatus(200);

        $this->putJson("/v2/session/publishing/{$publishing->id}", $this->manualPayload($user, [
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ]))->assertStatus(200);

        $publishing->refresh();
        $this->assertSame('pending', $publishing->status);
        $this->assertSame(2, $publishing->rounds()->count());
        $this->assertSame(2, $publishing->currentRound->round_no);

        // Both the v2 and v1 models only surface round 2's signees.
        $this->assertCount(2, $publishing->signees);
        $v1Publishing = \App\Models\Publishing\Publishing::findOrFail($publishing->id);
        $this->assertCount(2, $v1Publishing->signees);

        // Round 1's signees still exist untouched.
        $this->assertSame(2, Signee::where('publishingid', $publishing->id)->whereIn('id', $oldSigneeIds)->count());
    }

    public function test_cancel_unlocks_sheet(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id);
        [$publishing] = $this->submitTwoWriterRequest($user, $sheet);
        $this->assertNotNull($sheet->refresh()->lock_reason);

        $this->put("/v2/publishing/{$publishing->id}/cancel")->assertRedirect();

        $publishing->refresh();
        $this->assertSame('cancelled', $publishing->status);
        $this->assertNull($sheet->refresh()->lock_reason);
    }

    public function test_expiry_job_expires_round_and_unlocks_sheet(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id);
        [$publishing] = $this->submitTwoWriterRequest($user, $sheet);

        Publishing::whereKey($publishing->id)->update(['due_date' => now()->subDays(2)->toDateString()]);

        app(InvalidateExpiredRequest::class)->handle(app(SigningService::class));

        $publishing->refresh();
        $this->assertSame('expired', $publishing->status);
        $this->assertSame('expired', $publishing->currentRound->status);
        $this->assertNull($sheet->refresh()->lock_reason);
    }

    public function test_release_save_does_not_change_locked_sheet(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);

        $sheet = $this->makeSheet($profile->id, ['lock_reason' => 'Signing for request #1']);
        $this->addMember($sheet, 'original@example.com', ['name' => 'Original']);

        $track = Track::create([
            'profileid' => $profile->id,
            'title' => 'Song', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist']],
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 100,
            'split_sheet_id' => $sheet->id,
        ]);

        app(SplitSheetService::class)->syncTrackSheet($track, [
            ['name' => 'Someone Else', 'role' => 'author', 'share' => 100, 'email' => 'different@example.com'],
        ]);

        $sheet->refresh();
        $this->assertCount(1, $sheet->members);
        $this->assertSame('original@example.com', $sheet->members->first()->email);
    }

    public function test_old_round_token_cannot_sign(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        [, $coWriter] = $this->submitTwoWriterRequest($user);
        $oldToken = $coWriter->token;

        $this->post("/v2/sign/publishing/{$oldToken}/reject", ['reason' => 'No'])
            ->assertSessionDoesntHaveErrors();

        // Attempting to approve the same (now-terminal) token fails and changes nothing.
        $this->post("/v2/sign/publishing/{$oldToken}/approve", [
            'accept_terms' => 'on',
            'signature' => self::MOCK_SIGNATURE,
        ])->assertSessionHasErrors();

        $this->assertSame('rejected', $coWriter->fresh()->status);
    }

    public function test_other_users_cannot_view_or_cancel(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($owner);
        $this->actingAsUser($owner);
        [$publishing] = $this->submitTwoWriterRequest($owner);

        $stranger = User::factory()->create(['email' => 'stranger@example.com']);
        $this->createProfile($stranger);
        $this->actingAsUser($stranger);

        $this->get("/v2/publishing/{$publishing->id}")->assertStatus(404);
        $this->put("/v2/publishing/{$publishing->id}/cancel")->assertStatus(404);
    }

    public function test_v1_sign_link_redirects_v2_signee(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        [, $coWriter] = $this->submitTwoWriterRequest($user);

        $this->get("/sign/publishing/{$coWriter->token}")
            ->assertRedirect("/v2/sign/publishing/{$coWriter->token}");

        // The v1 approve route is also gated by the same middleware — it never
        // reaches v1's approval logic, so the signee is left untouched.
        $this->post("/sign/publishing/{$coWriter->token}/approve", [
            'accept_terms' => 'on',
            'signature' => self::MOCK_SIGNATURE,
        ])->assertRedirect("/v2/sign/publishing/{$coWriter->token}");

        $this->assertSame('pending', $coWriter->fresh()->status);
    }

    public function test_delete_removes_signatures_of_all_rounds(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        // Round 1: three writers. One approves (and gets a signature file), the
        // other rejects — the round (and request) end rejected regardless.
        $payload = $this->manualPayload($user, [
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 34],
                ['name' => 'Co Writer A', 'email' => 'coa@example.com', 'phone' => '0801', 'role' => 'author', 'share' => 33],
                ['name' => 'Co Writer B', 'email' => 'cob@example.com', 'phone' => '0802', 'role' => 'composer', 'share' => 33],
            ],
        ]);
        $id = $this->postJson('/v2/session/publishing', $payload)->json('id');
        $publishing = Publishing::findOrFail($id);
        $coA = $publishing->signees()->where('email', 'coa@example.com')->sole();
        $coB = $publishing->signees()->where('email', 'cob@example.com')->sole();

        // A signature file for coA, built directly rather than through the real
        // upload (which needs the GD extension to process the image) — the
        // point of this test is the delete cleanup, not upload processing.
        $signature = new File([
            'disk' => 'local', 'identifier' => 'files/test-signature.jpeg',
            'original_name' => 'Signature', 'mime_type' => 'image/jpeg', 'size' => 10,
            'type' => 'signature', 'uploaded_at' => now(),
        ]);
        $signature->owner()->associate($coA);
        $signature->save();
        $signatureId = $signature->id;

        app(SigningService::class)->approve($coA, true);
        app(SigningService::class)->reject($coB, 'No');
        $publishing->refresh();
        $this->assertSame('rejected', $publishing->status);

        // Round 2 exists purely so the delete has more than one round to clean up.
        $this->putJson("/v2/session/publishing/{$publishing->id}", array_merge($payload, ['status' => 'draft']))
            ->assertStatus(200);
        $this->putJson("/v2/session/publishing/{$publishing->id}", $payload)->assertStatus(200);
        Publishing::whereKey($publishing->id)->update(['status' => 'rejected']);

        $this->delete("/publishing/{$publishing->id}")->assertRedirect();

        $this->assertDatabaseMissing('filestorage', ['id' => $signatureId]);
        $this->assertDatabaseMissing('publishings', ['id' => $publishing->id]);
    }

    public function test_instrumental_established_sheet_with_authors_is_allowed(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'writer@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $track = Track::create([
            'profileid' => $profile->id,
            'title' => 'Instrumental Song', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist']],
            'instrumental' => true, 'lyrics' => '', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'duration' => 100,
            'isrc' => 'IDAAA2600777', 'sample' => 'https://example.com/sample.mp3',
        ]);

        $sheet = $this->makeSheet($profile->id, ['state' => 'established']);
        $this->addMember($sheet, 'writer@example.com', ['name' => 'Writer', 'role' => 'author', 'share' => 100]);

        $response = $this->postJson('/v2/session/publishing', [
            'status' => 'pending',
            'source' => 'existing_release',
            'track_id' => $track->id,
            'split_sheet_id' => $sheet->id,
            'accept_terms' => 'on',
            'songwriters' => [
                ['name' => $user->full_name, 'email' => 'writer@example.com', 'phone' => '0800', 'role' => 'author', 'share' => 100],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertSame('review', Publishing::findOrFail($response->json('id'))->status);
    }

    public function test_signing_completion_and_close_are_logged(): void
    {
        Notification::fake();
        Log::spy();

        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        [$completedPublishing, $completedCoWriter] = $this->submitTwoWriterRequest($user, null, [
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'complete@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ]);
        app(SigningService::class)->approve($completedCoWriter, true);

        [$rejectedPublishing, $rejectedCoWriter] = $this->submitTwoWriterRequest($user, null, [
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'reject@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ]);
        $this->post("/v2/sign/publishing/{$rejectedCoWriter->token}/reject", ['reason' => 'No'])
            ->assertSessionDoesntHaveErrors();

        Log::shouldHaveReceived('info')
            ->withArgs(fn ($message, $context = []) => $message === 'Signing round completed.'
                && array_key_exists('round_id', $context)
                && (int) $context['publishing_id'] === (int) $completedPublishing->id)
            ->once();

        Log::shouldHaveReceived('info')
            ->withArgs(fn ($message, $context = []) => $message === 'Signing round closed.'
                && array_key_exists('round_id', $context)
                && (int) $context['publishing_id'] === (int) $rejectedPublishing->id
                && $context['status'] === 'rejected')
            ->once();
    }

    /** Gate item 2/3: the guest sees only their own signature; the requester's page hides all of them. */
    public function test_guest_sees_own_signature_and_requester_view_hides_signatures(): void
    {
        Notification::fake();
        Storage::fake('local');
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        [$publishing, $coWriter] = $this->submitTwoWriterRequest($user);

        Storage::disk('local')->put('files/co-signature.png', 'PNGDATA');
        $signature = new File([
            'disk' => 'local', 'identifier' => 'files/co-signature.png',
            'original_name' => 'Signature', 'mime_type' => 'image/png', 'size' => 7,
            'type' => 'signature', 'uploaded_at' => now(),
        ]);
        $signature->owner()->associate($coWriter);
        $signature->save();

        $this->get("/v2/sign/publishing/{$coWriter->token}/signature")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');

        // A signee with no signature of their own gets nothing back.
        $ownerSignee = $publishing->signees()->where('email', $user->email)->sole();
        $this->get("/v2/sign/publishing/{$ownerSignee->token}/signature")->assertStatus(404);

        $this->get("/v2/publishing/{$publishing->id}")
            ->assertStatus(200)
            ->assertDontSee('alt="Signature"', false);
    }
}
