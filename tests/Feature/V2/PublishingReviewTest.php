<?php

namespace Tests\Feature\V2;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\File;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use App\V2\Domains\Publishing\Services\SigningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\V2\Concerns\CompletesPublishingReview;
use Tests\TestCase;

class PublishingReviewTest extends TestCase
{
    use CompletesPublishingReview;
    use RefreshDatabase;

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

    /** Admin requests are plain form posts: drop the JSON headers first. */
    /**
     * The v2 admin publishing routes gate on the *-publishing permission set.
     * In production the 2026_09_21_000000 backfill grants these to every role
     * that already held the matching *-releases permission; tests build roles
     * from scratch, so they grant them directly.
     */
    private function actingAsAdmin(array $slugs = ['view-publishing', 'manage-publishing-status'])
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'Admin', 'description' => 'Admin']);
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 'test']);
            $role->permissions()->attach($permission->id);
        }
        $admin->roles()->attach($role->id);

        $this->flushHeaders();

        return $this->actingAs($admin);
    }

    private function makeSheet(int $profileId, array $overrides = []): SplitSheet
    {
        return SplitSheet::create(array_merge([
            'profileid' => $profileId, 'title' => 'A Split', 'internal_number' => 'SS-001', 'state' => 'ready',
        ], $overrides));
    }

    private function addMember(SplitSheet $sheet, string $email, array $overrides = []): Member
    {
        return Member::create(array_merge([
            'split_sheet_id' => $sheet->id, 'name' => 'Member', 'role' => 'author', 'share' => 100, 'email' => $email,
        ], $overrides));
    }

    private function makeTrack(int $profileId, array $overrides = []): Track
    {
        return Track::create(array_merge([
            'profileid' => $profileId,
            'title' => 'Catalog Song',
            'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist One']],
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'isrc' => 'IDAAA2600001',
            'iswc' => 'T0000000001',
            'duration' => 210,
            'sample' => 'https://example.com/sample.mp3',
        ], $overrides));
    }

    private function payload(User $user, array $overrides = []): array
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
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ], $overrides);
    }

    /** Submits, as $user, then gets every signature: the request ends up under review. */
    private function signedRequest(User $user, ?SplitSheet $sheet = null, array $overrides = []): Publishing
    {
        $id = $this->postJson('/v2/session/publishing', $this->payload($user, array_merge(
            $sheet ? ['split_sheet_id' => $sheet->id] : [],
            $overrides,
        )))->assertStatus(200)->json('id');

        $publishing = Publishing::findOrFail($id);
        $coWriter = $publishing->signees()->where('email', 'co@example.com')->sole();
        app(SigningService::class)->approve($coWriter, true);

        return $publishing->refresh();
    }

    public function test_approve_records_the_establishment_and_keeps_signatures_on_signees(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $publishing = $this->signedRequest($user, $sheet);

        $round = $publishing->rounds()->latest('round_no')->firstOrFail();
        $signeeIds = $round->signees()->pluck('publishing_signees.id');

        // Signatures start out owned by the signees.
        $file = File::create([
            'profileid' => $profile->id,
            'owner_id' => $signeeIds->first(),
            'owner_type' => \App\Models\Publishing\Signee::class,
            'type' => 'signature', 'name' => 'sig.png',
            'identifier' => 'files/sig.png', 'size' => 1,
        ]);

        $this->actingAsAdmin()
            ->put(...$this->completion($publishing->id))
            ->assertSessionHasNoErrors();

        $establishment = SplitSheetEstablishment::where('split_sheet_id', $sheet->id)->firstOrFail();

        $this->assertSame((int) $publishing->id, (int) $establishment->publishing_id);
        $this->assertSame((int) $round->id, (int) $establishment->signing_round_id);
        $this->assertNotEmpty($establishment->roster);

        // The roster keeps the signee -> file link as the surviving reference.
        $entry = collect($establishment->roster)->firstWhere('signee_id', (int) $signeeIds->first());
        $this->assertNotNull($entry);
        $this->assertSame((int) $file->id, (int) $entry['signature_file_id']);

        // The signature stays owned by the signee — no re-owning.
        $file->refresh();
        $this->assertSame(\App\Models\Publishing\Signee::class, $file->owner_type);
        $this->assertSame((int) $signeeIds->first(), (int) $file->owner_id);
    }

    public function test_approve_establishes_existing_sheet_from_signed_list(): void
    {
        Notification::fake();
        Log::spy();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $publishing = $this->signedRequest($user, $sheet);

        $this->actingAsAdmin()
            ->put(...$this->completion($publishing->id))
            ->assertSessionHasNoErrors();

        $this->assertSame('completed', $publishing->refresh()->status);
        $sheet->refresh();
        $this->assertSame('established', $sheet->state);
        $this->assertNull($sheet->lock_reason);
        $this->assertCount(2, $sheet->members);
        $this->assertTrue($sheet->members->contains('email', 'co@example.com'));
        Log::shouldHaveReceived('info')
            ->withArgs(fn ($m, $c = []) => $m === 'Publishing request approved; split sheet established.'
                && (int) $c['sheet_id'] === (int) $sheet->id)
            ->once();
    }

    public function test_approve_creates_unlinked_sheet_for_manual_entry(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $this->actingAsAdmin()->put(...$this->completion($publishing->id))->assertSessionHasNoErrors();

        $publishing->refresh();
        $this->assertNotNull($publishing->split_sheet_id);
        $sheet = SplitSheet::findOrFail($publishing->split_sheet_id);
        $this->assertSame('established', $sheet->state);
        $this->assertCount(2, $sheet->members);
        $this->assertSame('Manual Song', $sheet->title);
        $this->assertNull($sheet->track_id);
        $this->assertStringStartsWith('SS-P', $sheet->internal_number);
        $this->assertSame((int) $sheet->id, (int) $publishing->currentRound->split_sheet_id);
    }

    public function test_approve_links_new_sheet_to_catalog_track(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $track = $this->makeTrack($profile->id, ['isrc' => 'IDAAA2698765']);

        $publishing = $this->signedRequest($user, null, [
            'source' => 'existing_release',
            'track_id' => $track->id,
        ]);

        $this->actingAsAdmin()->put(...$this->completion($publishing->id))->assertSessionHasNoErrors();

        $publishing->refresh();
        $sheet = SplitSheet::findOrFail($publishing->split_sheet_id);
        $this->assertSame((int) $track->id, (int) $sheet->track_id);
        $this->assertSame((int) $sheet->id, (int) $track->fresh()->split_sheet_id);
        $this->assertStringStartsWith('SS-', $sheet->internal_number);
        $this->assertStringNotContainsString('SS-P', $sheet->internal_number);
    }

    public function test_approve_creates_sheet_when_catalog_track_was_deleted(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $track = $this->makeTrack($profile->id, ['isrc' => 'IDAAA2698765']);

        $publishing = $this->signedRequest($user, null, [
            'source' => 'existing_release',
            'track_id' => $track->id,
        ]);

        // The track disappears; the request's own track_id follows via nullOnDelete.
        Track::whereKey($track->id)->delete();
        $this->assertNull($publishing->fresh()->track_id);

        $this->actingAsAdmin()->put(...$this->completion($publishing->id))->assertSessionHasNoErrors();

        $publishing->refresh();
        $sheet = SplitSheet::findOrFail($publishing->split_sheet_id);
        $this->assertSame('established', $sheet->state);
        $this->assertNull($sheet->track_id);
        $this->assertStringStartsWith('SS-P', $sheet->internal_number);
        // The request kept the track's title (copied in at submit) even after the track is gone.
        $this->assertSame('Catalog Song', $sheet->title);
    }

    public function test_approve_on_established_sheet_request_only_completes(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id, ['state' => 'established']);
        $this->addMember($sheet, 'owner@example.com', ['name' => $user->full_name, 'share' => 60]);
        $this->addMember($sheet, 'co@example.com', ['name' => 'Co Writer', 'share' => 40]);

        $id = $this->postJson('/v2/session/publishing', $this->payload($user, ['split_sheet_id' => $sheet->id]))->json('id');
        $publishing = Publishing::findOrFail($id);
        $this->assertSame('review', $publishing->status);

        // Reusing an established sheet opens no signing round.
        $this->assertSame(0, $publishing->rounds()->count());
        $this->assertSame(0, $publishing->signees()->count());

        $this->actingAsAdmin()->put(...$this->completion($id))->assertSessionHasNoErrors();

        $this->assertSame('completed', $publishing->refresh()->status);
        $this->assertEqualsCanonicalizing([60.0, 40.0], $sheet->refresh()->members->pluck('share')->map(fn ($s) => (float) $s)->all());

        // Approving a reuse writes no new establishment row — the sheet was already
        // established and this request had no round to record.
        $this->assertSame(0, SplitSheetEstablishment::where('split_sheet_id', $sheet->id)->count());
    }

    public function test_reject_releases_ready_sheet_unchanged_and_records_round(): void
    {
        Notification::fake();
        Log::spy();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, 'owner@example.com', ['name' => $user->full_name]);
        $publishing = $this->signedRequest($user, $sheet);

        $this->actingAsAdmin()
            ->put(route('v2.admin.publishing.reject', $publishing->id), ['reason' => 'Wrong shares'])
            ->assertSessionHasNoErrors();

        $publishing->refresh();
        $this->assertSame('rejected', $publishing->status);
        $this->assertSame('Wrong shares', $publishing->reason);
        $this->assertSame('admin_rejected', $publishing->currentRound->status);
        $this->assertSame('Wrong shares', $publishing->currentRound->reason);

        $sheet->refresh();
        $this->assertSame('ready', $sheet->state);
        $this->assertNull($sheet->lock_reason);
        $this->assertCount(1, $sheet->members);
        Log::shouldHaveReceived('info')
            ->withArgs(fn ($m) => $m === 'Publishing request rejected by admin.')
            ->once();
    }

    public function test_resubmit_after_admin_reject_opens_next_round(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $publishing = $this->signedRequest($user, $sheet);
        $isrc = $publishing->isrc;
        $this->actingAsAdmin()->put(route('v2.admin.publishing.reject', $publishing->id), ['reason' => 'Fix it']);

        $this->actingAsUser($user)
            ->putJson("/v2/session/publishing/{$publishing->id}", $this->payload($user, ['split_sheet_id' => $sheet->id, 'isrc' => $isrc]))
            ->assertStatus(200);

        $publishing->refresh();
        $this->assertSame('pending', $publishing->status);
        $this->assertSame(2, (int) $publishing->currentRound->round_no);
        $this->assertNotNull($sheet->refresh()->lock_reason);

        $this->assertDatabaseHas('publishing_histories', [
            'publishing_id' => $publishing->id,
            'action' => 'resubmit',
            'message' => 'Request resubmitted after revision',
            'type' => 'waiting',
        ]);
    }

    public function test_review_actions_need_review_status_permission_and_reason(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $pendingId = $this->postJson('/v2/session/publishing', $this->payload($user))->json('id');

        // Still signing: refused.
        $this->actingAsAdmin()->put(...$this->completion($pendingId))->assertSessionHasErrors('status');
        $this->assertSame('pending', Publishing::findOrFail($pendingId)->status);

        $this->actingAsUser($user);
        $review = $this->signedRequest($user);

        $this->actingAsAdmin(['view-publishing'])->put(...$this->completion($review->id))->assertStatus(403);
        $this->actingAsAdmin()->put(route('v2.admin.publishing.reject', $review->id), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame('review', $review->refresh()->status);
    }

    /**
     * The v1 admin page used to redirect a source-marked request to the v2 page.
     * That discrimination is gone: each listing links to its own generation's
     * pages, so a request reached from the v1 listing stays on the v1 page.
     */
    public function test_v1_admin_page_renders_a_request_the_v2_wizard_created(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $this->actingAsAdmin(['view-publishing', 'manage-publishing-status'])
            ->get(route('admin.publishing.show', $publishing->id))
            ->assertRedirect(route('v2.admin.publishing.show', $publishing->id));

        $this->assertSame('review', $publishing->refresh()->status);
    }

    public function test_admin_v2_page_shows_v2_actions_and_signatures(): void
    {
        Notification::fake();
        Storage::fake('local');
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);

        $coWriter = $publishing->signees()->where('email', 'co@example.com')->sole();
        Storage::disk('local')->put('files/co-signature.png', 'PNGDATA');
        $signature = new File([
            'disk' => 'local', 'identifier' => 'files/co-signature.png',
            'original_name' => 'Signature', 'mime_type' => 'image/png', 'size' => 7,
            'type' => 'signature', 'uploaded_at' => now(),
        ]);
        $signature->owner()->associate($coWriter);
        $signature->save();

        $response = $this->actingAsAdmin()->get(route('v2.admin.publishing.show', $publishing->id));

        $response->assertStatus(200)
            ->assertSee(route('v2.admin.publishing.process_upload', $publishing->id), false)
            ->assertSee(route('v2.admin.publishing.reject', $publishing->id), false)
            ->assertSee('alt="Signature"', false)
            ->assertSee('/file/access/', false)
            ->assertDontSee('contract_number', false);
    }

    /** A raw status write to 'review' opens no signing round, so the roster must still be visible. */
    public function test_a_raw_review_without_a_round_shows_the_temporary_roster(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);

        $publishing = Publishing::create([
            'profileid' => $profile->id,
            'title' => 'Raw Review Song',
            'status' => 'review',
            'source' => 'manual_entry',
            'language' => 'id',
            'songwriters' => json_encode([
                ['name' => 'Writer One', 'email' => 'w1@example.com', 'role' => 'author', 'share' => 100],
            ]),
        ]);

        $this->actingAsAdmin()
            ->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertStatus(200)
            ->assertSee('No signing round was opened')
            ->assertSee('Writer One')
            ->assertSee('Lyricist (author)');
    }

    /** The requester's own page shows the same temporary roster fallback. */
    public function test_the_requester_also_sees_the_temporary_roster(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);

        $publishing = Publishing::create([
            'profileid' => $profile->id,
            'title' => 'Raw Review Song',
            'status' => 'review',
            'source' => 'manual_entry',
            'language' => 'id',
            'songwriters' => json_encode([
                ['name' => 'Writer One', 'email' => 'w1@example.com', 'role' => 'author', 'share' => 100],
            ]),
        ]);

        $this->actingAsUser($user)
            ->get(route('v2.publishing.show', $publishing->id))
            ->assertStatus(200)
            ->assertSee('No signing round was opened')
            ->assertSee('Writer One');
    }

    /** The requester never sees the sheet next to the signing list: only once it is theirs. */
    public function test_requester_sees_the_split_sheet_only_after_completion(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, 'someone@example.com', ['name' => 'Existing Member']);
        $publishing = $this->signedRequest($user, $sheet);

        // Under review: the signing attempt is the only songwriter list on the page.
        $this->get("/v2/publishing/{$publishing->id}")
            ->assertStatus(200)
            ->assertSee('Songwriters & signing')
            ->assertDontSee('Split sheet SS-001')
            ->assertDontSee('Existing Member');

        $this->actingAsAdmin()->put(...$this->completion($publishing->id))->assertSessionHasNoErrors();

        // Completed: the sheet it established now appears, alongside the attempt history.
        $this->actingAsUser($user)
            ->get("/v2/publishing/{$publishing->id}")
            ->assertStatus(200)
            ->assertSee('Split sheet SS-001')
            ->assertSee('Songwriters & signing');
    }

    /** Staff see which sheet an attempt writes to, and its licensing type — never its current members. */
    public function test_admin_sees_sheet_reference_and_licensing_but_not_the_current_members(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, 'someone@example.com', ['name' => 'Existing Member']);
        $publishing = $this->signedRequest($user, $sheet);

        $this->actingAsAdmin()
            ->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertStatus(200)
            ->assertSee('Split sheet SS-001')
            ->assertSee('Synchronization Licensing Type')
            ->assertDontSee('Existing Member');

        $this->actingAsAdmin()->put(...$this->completion($publishing->id))->assertSessionHasNoErrors();

        // Once established, the sheet is the live record and its members are shown.
        $this->actingAsAdmin()
            ->get(route('v2.admin.publishing.show', $publishing->id))
            ->assertStatus(200)
            ->assertSee('Split sheet SS-001')
            ->assertSee('Co Writer');
    }

    /** Licensing is between the publisher and the requester: not on the requester's or guest's page. */
    public function test_sync_licensing_is_hidden_from_requester_and_guest(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);
        $publishing = $this->signedRequest($user);
        $coWriter = $publishing->signees()->where('email', 'co@example.com')->sole();

        $this->get("/v2/publishing/{$publishing->id}")
            ->assertStatus(200)
            ->assertDontSee('Synchronization Licensing Type');

        $this->get("/v2/sign/publishing/{$coWriter->token}")
            ->assertStatus(200)
            ->assertDontSee('Synchronization Licensing Type');
    }

    public function test_locked_sheet_shows_generic_reason(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $sheet = $this->makeSheet($profile->id);
        $this->postJson('/v2/session/publishing', $this->payload($user, ['split_sheet_id' => $sheet->id]))->assertStatus(200);

        $this->getJson('/v2/session/publishing/split-sheets')
            ->assertJsonPath('data.0.locked', true)
            ->assertJsonPath('data.0.reason', __('This split sheet is currently in process by another request.'));
    }
}
