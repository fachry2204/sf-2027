<?php

namespace Tests\Feature\V2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Notifications\GuestSigning;
use Illuminate\Support\Facades\DB;

class PublishingSubmitTest extends TestCase
{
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
            'feature_publishing' => 1,
            // The customer routes gate on this via CustomerVerified; the default
            // 'pending' would return 403 before validation ever runs.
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

    /** A full, otherwise-valid manual-entry submit payload. Tests override what they need. */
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

    public function test_existing_track_submit_copies_track_data_and_skips_track_rules(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $track = $this->makeTrack($profile->id, [
            'title' => 'Original Song', 'isrc' => 'IDAAA2600123', 'iswc' => 'T1234567890', 'duration' => 200,
        ]);

        $response = $this->postJson('/v2/session/publishing', [
            'status' => 'pending',
            'source' => 'existing_release',
            'track_id' => $track->id,
            'accept_terms' => 'on',
            // No title/isrc/genre/duration/sample/performer sent — none of it is checked.
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
            ],
        ]);

        $response->assertStatus(200);
        $publishing = Publishing::findOrFail($response->json('id'));
        $this->assertSame('Original Song', $publishing->title);
        $this->assertSame('IDAAA2600123', $publishing->isrc);
        $this->assertSame(200, ($publishing->duration_minute * 60) + $publishing->duration_second);
    }

    public function test_zero_share_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 100],
                ['name' => 'Second Writer', 'email' => 'second@example.com', 'phone' => '0801', 'role' => 'author', 'share' => 0],
            ],
        ]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['songwriters.1.share']);
    }

    public function test_duplicate_name_or_email_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Second Writer', 'email' => strtoupper($user->email), 'phone' => '0801', 'role' => 'author', 'share' => 50],
            ],
        ]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['songwriters.1.email']);
    }

    public function test_instrumental_track_allows_only_composers(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'instrumental' => true,
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 100],
            ],
        ]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['songwriters.0.role']);
    }

    public function test_requester_may_be_any_row(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'songwriters' => [
                ['name' => 'First Writer', 'email' => 'first@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author', 'share' => 50],
            ],
        ]));

        $response->assertStatus(200);
    }

    public function test_requester_publisher_is_forced_to_soundfresh(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $id = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'songwriters' => [
                ['name' => 'First Writer', 'email' => 'first@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50, 'publisher' => 'Indie Pub'],
                ['name' => $user->full_name, 'email' => strtoupper($user->email), 'phone' => '0800', 'role' => 'author', 'share' => 50, 'publisher' => 'Other Co'],
            ],
        ]))->assertStatus(200)->json('id');

        $signees = Publishing::findOrFail($id)->signees->keyBy(fn ($s) => strtolower($s->email));
        $this->assertSame('Soundfresh', $signees[strtolower($user->email)]->publisher);
        $this->assertSame('Indie Pub', $signees['first@example.com']->publisher);
    }

    public function test_submit_on_locked_sheet_is_refused(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id, ['lock_reason' => 'Signing for request #1']);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'split_sheet_id' => $sheet->id,
        ]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['split_sheet_id']);
        $this->assertDatabaseHas('split_sheets', ['id' => $sheet->id, 'lock_reason' => 'Signing for request #1']);
    }

    public function test_non_owner_member_cannot_change_ready_sheet_list(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);

        $member = User::factory()->create(['email' => 'member@example.com']);
        $this->createProfile($member);
        $this->actingAsUser($member);

        $sheet = $this->makeSheet($ownerProfile->id);
        $this->addMember($sheet, 'member@example.com', ['name' => 'Sheet Member', 'share' => 100]);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($member, [
            'split_sheet_id' => $sheet->id,
            'songwriters' => [
                ['name' => $member->full_name, 'email' => 'member@example.com', 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
            ],
        ]));

        $response->assertStatus(200);
        $publishing = Publishing::findOrFail($response->json('id'));
        $signee = $publishing->signees()->sole();
        // The sheet's own member record won, not the submitted name.
        $this->assertSame('Sheet Member', $signee->full_name);
    }

    public function test_member_can_use_a_track_they_dont_own_via_its_established_sheet(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $ownerProfile = $this->createProfile($owner);

        $member = User::factory()->create(['email' => 'member@example.com']);
        $this->createProfile($member);
        $this->actingAsUser($member);

        $sheet = $this->makeSheet($ownerProfile->id, ['state' => 'established']);
        // Both directions of the link, matching what SplitSheetService::createEstablishedFor sets.
        $track = $this->makeTrack($ownerProfile->id, ['title' => 'Shared Song', 'split_sheet_id' => $sheet->id]);
        $sheet->update(['track_id' => $track->id]);
        $this->addMember($sheet, 'owner@example.com', ['name' => 'Owner', 'share' => 60]);
        $this->addMember($sheet, 'member@example.com', ['name' => 'Member', 'share' => 40]);

        // Reaching this track only through the sheet's own track list (Step 1's
        // "start from an established split" flow) — the member owns neither.
        $response = $this->postJson('/v2/session/publishing', [
            'status' => 'pending',
            'source' => 'established_split',
            'track_id' => $track->id,
            'split_sheet_id' => $sheet->id,
            'accept_terms' => 'on',
            'songwriters' => [
                ['name' => $member->full_name, 'email' => 'member@example.com', 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
            ],
        ]);

        $response->assertStatus(200);
        $publishing = Publishing::findOrFail($response->json('id'));
        $this->assertSame((int) $track->id, (int) $publishing->track_id);
        $this->assertSame('Shared Song', $publishing->title);
        $this->assertSame('review', $publishing->status);
    }

    public function test_established_sheet_skips_signing(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'writer@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id, ['state' => 'established']);
        $this->addMember($sheet, 'writer@example.com', ['name' => 'Writer One', 'share' => 60]);
        $this->addMember($sheet, 'other@example.com', ['name' => 'Writer Two', 'share' => 40]);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'split_sheet_id' => $sheet->id,
            'songwriters' => [
                ['name' => $user->full_name, 'email' => 'writer@example.com', 'phone' => '0800', 'role' => 'author_composer', 'share' => 100],
            ],
        ]));

        $response->assertStatus(200);
        $publishing = Publishing::findOrFail($response->json('id'));
        $this->assertSame('review', $publishing->status);

        // Reusing an established sheet opens no signing round at all.
        $this->assertCount(0, $publishing->rounds);
        $this->assertCount(0, $publishing->signees);

        Notification::assertNotSentTo(new \Illuminate\Notifications\AnonymousNotifiable(), GuestSigning::class);
        $sheet->refresh();
        $this->assertSame('established', $sheet->state);
        $this->assertNull($sheet->lock_reason);
    }

    public function test_ready_sheet_submit_locks_sheet_and_opens_round_1(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'split_sheet_id' => $sheet->id,
            'songwriters' => [
                ['name' => $user->full_name, 'email' => 'owner@example.com', 'phone' => '0800', 'role' => 'author', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '0801', 'role' => 'composer', 'share' => 50],
            ],
        ]));

        $response->assertStatus(200);
        $publishing = Publishing::findOrFail($response->json('id'));
        $this->assertSame('pending', $publishing->status);

        $round = $publishing->currentRound;
        $this->assertNotNull($round);
        $this->assertSame(1, $round->round_no);
        $this->assertSame('open', $round->status);

        $sheet->refresh();
        $this->assertNotNull($sheet->lock_reason);
        $this->assertSame('ready', $sheet->state);
    }

    public function test_draft_update_saves_the_requested_draft(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $first = $this->postJson('/v2/session/publishing', [
            'status' => 'draft', 'source' => 'manual_entry', 'title' => 'Draft One',
        ])->json('id');
        $second = $this->postJson('/v2/session/publishing', [
            'status' => 'draft', 'source' => 'manual_entry', 'title' => 'Draft Two',
        ])->json('id');

        $this->putJson("/v2/session/publishing/{$second}", [
            'status' => 'draft', 'source' => 'manual_entry', 'title' => 'Draft Two Updated',
        ])->assertStatus(200);

        $this->assertSame('Draft One', Publishing::findOrFail($first)->title);
        $this->assertSame('Draft Two Updated', Publishing::findOrFail($second)->title);
    }

    public function test_submitted_request_cannot_be_updated(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $id = $this->postJson('/v2/session/publishing', $this->manualPayload($user))->json('id');
        $publishing = Publishing::findOrFail($id);
        $this->assertNotSame('draft', $publishing->status);

        $this->putJson("/v2/session/publishing/{$id}", [
            'status' => 'draft', 'source' => 'manual_entry', 'title' => 'Changed Title',
        ])
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                'Cannot process publishing with the current status: review. Allowed statuses: draft, rejected, expired',
            );

        $this->assertSame('Manual Song', Publishing::findOrFail($id)->title);
    }

    public function test_save_draft_returns_edit_redirect_and_submit_returns_show_redirect(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $draft = $this->postJson('/v2/session/publishing', [
            'status' => 'draft', 'source' => 'manual_entry', 'title' => 'Draft One',
        ]);
        $draftId = $draft->json('id');
        $this->assertStringEndsWith("/v2/publishing/{$draftId}/edit", $draft->json('redirect'));

        $submit = $this->postJson('/v2/session/publishing', $this->manualPayload($user));
        $submitId = $submit->json('id');
        $this->assertStringEndsWith("/v2/publishing/{$submitId}", $submit->json('redirect'));
        $this->assertStringNotContainsString('/edit', $submit->json('redirect'));
    }

    public function test_profile_cannot_hold_a_track_in_two_requests(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $track = $this->makeTrack($profile->id);

        $payload = [
            'status' => 'draft', 'source' => 'existing_release', 'track_id' => $track->id,
        ];
        $first = $this->postJson('/v2/session/publishing', $payload)->assertStatus(200)->json('id');

        // A second request for the same track is refused.
        $this->postJson('/v2/session/publishing', $payload)
            ->assertStatus(422)
            ->assertJsonPath('errors.track_id.0', 'You already have a publishing request for this track.');

        // Re-saving the first request is fine.
        $this->putJson("/v2/session/publishing/{$first}", $payload)->assertStatus(200);

        // Cancelled frees the track.
        Publishing::whereKey($first)->update(['status' => 'cancelled']);
        $this->postJson('/v2/session/publishing', $payload)->assertStatus(200);
    }

    public function test_another_profile_can_request_the_same_track(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $ownerProfile = $this->createProfile($owner);
        $member = User::factory()->create(['email' => 'member@example.com']);
        $this->createProfile($member);

        $sheet = $this->makeSheet($ownerProfile->id, ['state' => 'established']);
        $track = $this->makeTrack($ownerProfile->id, ['split_sheet_id' => $sheet->id]);
        $sheet->update(['track_id' => $track->id]);
        $this->addMember($sheet, 'owner@example.com', ['name' => 'Owner', 'share' => 50]);
        $this->addMember($sheet, 'member@example.com', ['name' => 'Member', 'share' => 50]);

        $payload = [
            'status' => 'draft', 'source' => 'established_split',
            'track_id' => $track->id, 'split_sheet_id' => $sheet->id,
        ];

        $this->actingAsUser($owner)->postJson('/v2/session/publishing', $payload)->assertStatus(200);
        $this->actingAsUser($member)->postJson('/v2/session/publishing', $payload)->assertStatus(200);
    }

    public function test_form_lists_requested_tracks_except_the_edited_request(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $track = $this->makeTrack($profile->id);

        $id = $this->postJson('/v2/session/publishing', [
            'status' => 'draft', 'source' => 'existing_release', 'track_id' => $track->id,
        ])->json('id');

        $this->getJson('/v2/session/publishing/form')->assertJsonPath('requestedTrackIds', [$track->id]);
        $this->getJson("/v2/session/publishing/{$id}/form")->assertJsonPath('requestedTrackIds', []);
    }

    public function test_company_profile_cannot_create_but_can_edit_existing(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);
        $draft = $this->postJson('/v2/session/publishing', $this->manualPayload($user, ['status' => 'draft']))->json('id');

        $profile->forceFill(['is_company' => 1])->save();
        // Re-authenticate so the guard drops its cached (pre-mutation) profile relation.
        $this->actingAsUser($user->fresh());

        $this->postJson('/v2/session/publishing', $this->manualPayload($user, ['status' => 'draft']))->assertStatus(403);
        $this->getJson('/v2/session/publishing/form')->assertStatus(403);
        $this->get('/v2/publishing/create')->assertStatus(403);
        $this->putJson("/v2/session/publishing/{$draft}", $this->manualPayload($user, ['status' => 'draft']))->assertStatus(200);
    }

    public function test_same_isrc_cannot_be_requested_twice_by_one_profile(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $first = $this->postJson('/v2/session/publishing', $this->manualPayload($user, ['status' => 'draft', 'isrc' => 'IDAAA2699999']))
            ->assertStatus(200)->json('id');

        // Same code typed differently is still the same song.
        $this->postJson('/v2/session/publishing', $this->manualPayload($user, ['status' => 'draft', 'isrc' => 'id-aaa-26-99999']))
            ->assertStatus(422)
            ->assertJsonPath('errors.isrc.0', 'You already have a publishing request for this ISRC.');

        // A catalog track carrying that ISRC is the same song too.
        $track = $this->makeTrack($profile->id, ['isrc' => 'IDAAA2699999']);
        $this->postJson('/v2/session/publishing', ['status' => 'draft', 'source' => 'existing_release', 'track_id' => $track->id])
            ->assertStatus(422)
            ->assertJsonPath('errors.isrc.0', 'You already have a publishing request for this ISRC.');

        // Re-saving the first request is fine; cancelling it frees the ISRC.
        $this->putJson("/v2/session/publishing/{$first}", $this->manualPayload($user, ['status' => 'draft', 'isrc' => 'IDAAA2699999']))
            ->assertStatus(200);
        Publishing::whereKey($first)->update(['status' => 'cancelled']);
        $this->postJson('/v2/session/publishing', $this->manualPayload($user, ['status' => 'draft', 'isrc' => 'IDAAA2699999']))
            ->assertStatus(200);
    }

    public function test_draft_without_isrc_is_not_checked_by_isrc(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        $this->postJson('/v2/session/publishing', ['status' => 'draft', 'source' => 'manual_entry', 'title' => 'One'])->assertStatus(200);
        $this->postJson('/v2/session/publishing', ['status' => 'draft', 'source' => 'manual_entry', 'title' => 'Two'])->assertStatus(200);
    }

    public function test_submit_records_a_history_entry(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        $id = $this->postJson('/v2/session/publishing', $this->manualPayload($user))->json('id');

        $this->assertDatabaseHas('publishing_histories', [
            'publishing_id' => $id,
            'action' => 'submit',
            'message' => 'Request submitted by user',
            'type' => 'waiting',
        ]);
    }

    public function test_owner_contact_fields_are_taken_from_profile_and_not_required(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $profile = $this->createProfile($user);
        $profile->forceFill(['phone' => ''])->save();
        $this->actingAsUser($user);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '', 'role' => 'author_composer', 'share' => 100],
            ],
        ]));

        $response->assertStatus(200);
    }

    public function test_non_owner_phone_is_still_required(): void
    {
        $user = User::factory()->create(['email' => 'creator@example.com']);
        $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->postJson('/v2/session/publishing', $this->manualPayload($user, [
            'songwriters' => [
                ['name' => $user->full_name, 'email' => $user->email, 'phone' => '0800', 'role' => 'author_composer', 'share' => 50],
                ['name' => 'Co Writer', 'email' => 'co@example.com', 'phone' => '', 'role' => 'author', 'share' => 50],
            ],
        ]));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['songwriters.1.phone']);
    }
}
