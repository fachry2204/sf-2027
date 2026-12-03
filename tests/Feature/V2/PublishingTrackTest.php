<?php

namespace Tests\Feature\V2;

use App\Models\User\Profile;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingTrack;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Services\PublishingTrackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The recording a publishing request describes, and the boundary that keeps it
 * out of the aggregator.
 */
class PublishingTrackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('_genres')->insert(['id' => 1, 'name' => 'Pop', 'is_active' => 1]);
    }

    private function makeProfile(string $email = 'owner@example.com'): Profile
    {
        $user = User::factory()->create(['email' => $email]);

        $profile = new Profile([
            'firstname' => 'Owner', 'lastname' => 'User', 'phone' => '1', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S', 'zip' => '1',
            'bankname' => 'B', 'bankbranch' => 'B', 'accountname' => 'A', 'accountnumber' => '1',
            'feature_publishing' => 1, 'status' => 'verified',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $profile;
    }

    private function sheet(int $profileId, string $number, array $memberEmails = []): SplitSheet
    {
        $sheet = SplitSheet::create([
            'profileid' => $profileId, 'title' => 'Sheet',
            'internal_number' => $number, 'state' => 'established',
        ]);

        foreach ($memberEmails as $i => $email) {
            Member::create([
                'split_sheet_id' => $sheet->id, 'name' => 'Writer '.$i,
                'email' => $email, 'role' => 'author', 'share' => 100 / max(count($memberEmails), 1),
            ]);
        }

        return $sheet->fresh('members');
    }

    private function request(int $profileId, ?int $sheetId, string $isrc, array $overrides = []): Publishing
    {
        return Publishing::create(array_merge([
            'profileid' => $profileId, 'title' => 'Song', 'language' => 'id',
            'status' => 'review', 'source' => 'manual_entry',
            'split_sheet_id' => $sheetId, 'isrc' => $isrc,
            'duration_minute' => 3, 'duration_second' => 20, 'genre' => 1,
        ], $overrides));
    }

    private function service(): PublishingTrackService
    {
        return app(PublishingTrackService::class);
    }

    /* ---------------------------------------------------------------- */

    public function test_completion_creates_a_record_with_a_normalised_isrc(): void
    {
        $profile = $this->makeProfile();
        $sheet = $this->sheet($profile->id, 'SS-000001');
        $request = $this->request($profile->id, $sheet->id, 'id-a25-0 0001');

        $request->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $record = $request->fresh()->publishingTrack;
        $this->assertNotNull($record, 'the observer should have created a record');
        $this->assertSame('IDA2500001', $record->isrc);
        $this->assertSame($sheet->id, (int) $record->split_sheet_id);
        $this->assertSame($request->id, (int) $record->publishing_id, 'provenance is recorded');
    }

    public function test_a_second_request_with_the_same_isrc_links_rather_than_duplicating(): void
    {
        $profile = $this->makeProfile();
        $sheet = $this->sheet($profile->id, 'SS-000002');

        $first = $this->request($profile->id, $sheet->id, 'IDA2500002');
        $first->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $second = $this->request($profile->id, $sheet->id, 'IDA2500002');
        $second->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $this->assertSame(1, PublishingTrack::count());
        $this->assertSame(
            (int) $first->fresh()->publishing_track_id,
            (int) $second->fresh()->publishing_track_id,
        );
    }

    public function test_a_sheet_member_from_another_profile_may_link(): void
    {
        $owner = $this->makeProfile('a@example.com');
        $member = $this->makeProfile('b@example.com');
        $sheet = $this->sheet($owner->id, 'SS-000003', ['a@example.com', 'b@example.com']);

        $this->request($owner->id, $sheet->id, 'IDA2500003')
            ->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $theirs = $this->request($member->id, $sheet->id, 'IDA2500003');
        $theirs->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $this->assertSame(1, PublishingTrack::count());
        $this->assertNotNull($theirs->fresh()->publishing_track_id);
    }

    public function test_a_stranger_claiming_the_same_isrc_is_refused(): void
    {
        $owner = $this->makeProfile('a@example.com');
        $stranger = $this->makeProfile('z@example.com');

        $ownerSheet = $this->sheet($owner->id, 'SS-000004', ['a@example.com']);
        $strangerSheet = $this->sheet($stranger->id, 'SS-000005', ['z@example.com']);

        $this->request($owner->id, $ownerSheet->id, 'IDA2500004')
            ->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $theirs = $this->request($stranger->id, $strangerSheet->id, 'IDA2500004');

        $this->expectException(ValidationException::class);
        $theirs->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();
    }

    public function test_no_record_without_a_split_sheet(): void
    {
        $profile = $this->makeProfile();
        $request = $this->request($profile->id, null, 'IDA2500006');

        $request->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $this->assertNull($request->fresh()->publishing_track_id);
        $this->assertSame(0, PublishingTrack::count());
    }

    public function test_no_record_without_an_isrc(): void
    {
        $profile = $this->makeProfile();
        $sheet = $this->sheet($profile->id, 'SS-000007');
        $request = $this->request($profile->id, $sheet->id, '');

        $request->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $this->assertNull($request->fresh()->publishing_track_id);
        $this->assertSame(0, PublishingTrack::count(), 'a blank identifier must not reserve the unique slot');
    }

    public function test_the_sheet_listing_includes_the_described_recording(): void
    {
        $profile = $this->makeProfile();
        $sheet = $this->sheet($profile->id, 'SS-000008', ['owner@example.com']);

        $this->request($profile->id, $sheet->id, 'IDA2500008')
            ->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $listed = $this->service()->forSheet($sheet->id, $profile->id);

        $this->assertCount(1, $listed);
        $this->assertSame('IDA2500008', $listed->first()->isrc);
    }

    public function test_a_released_track_wins_the_dedupe(): void
    {
        $profile = $this->makeProfile('owner@example.com');
        $sheet = $this->sheet($profile->id, 'SS-000009', ['owner@example.com']);

        $this->request($profile->id, $sheet->id, 'IDA2500009')
            ->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        Track::create([
            'profileid' => $profile->id, 'title' => 'Released Song', 'titlelang' => 'id',
            'genre' => 1, 'isrc' => 'IDA2500009', 'duration' => 200,
            'split_sheet_id' => $sheet->id, 'primaryartists' => [['name' => 'A']],
        ]);

        $sheets = app(\App\V2\Domains\Publishing\Services\SplitSheetService::class)
            ->listForUser($profile->user);

        $entries = collect($sheets)->firstWhere('id', $sheet->id)['associatedTracks'] ?? [];

        $this->assertCount(1, $entries, 'one recording, listed once');
        $this->assertSame('track', $entries[0]['kind']);
    }

    public function test_deleting_the_last_request_removes_the_record(): void
    {
        $profile = $this->makeProfile();
        $sheet = $this->sheet($profile->id, 'SS-000010');
        $request = $this->request($profile->id, $sheet->id, 'IDA2500010');
        $request->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $record = $request->fresh()->publishingTrack;
        $this->assertNotNull($record);

        $request->delete();
        $this->service()->deleteIfUnused($record, (int) $request->id);

        $this->assertSame(0, PublishingTrack::count());
    }

    public function test_a_record_shared_by_two_requests_survives_one_deletion(): void
    {
        $profile = $this->makeProfile();
        $sheet = $this->sheet($profile->id, 'SS-000011');

        $first = $this->request($profile->id, $sheet->id, 'IDA2500011');
        $first->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();
        $second = $this->request($profile->id, $sheet->id, 'IDA2500011');
        $second->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $record = $first->fresh()->publishingTrack;

        $first->delete();
        $this->service()->deleteIfUnused($record, (int) $first->id);

        $this->assertSame(1, PublishingTrack::count(), 'the other request still uses it');
        $this->assertNotNull($second->fresh()->publishing_track_id);
    }

    /* ---------------------------------------------------------------- */
    /* The boundary: nothing here may reach the aggregator.              */
    /* ---------------------------------------------------------------- */

    /**
     * A real released track is present so this shows the described recording is
     * EXCLUDED, rather than passing merely because nothing exists.
     */
    public function test_a_described_recording_never_appears_in_the_release_picker(): void
    {
        $profile = $this->makeProfile();
        $sheet = $this->sheet($profile->id, 'SS-000012');

        $this->request($profile->id, $sheet->id, 'IDA2500012')
            ->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $release = \App\V2\Domains\Aggregator\Models\Release::create([
            'profileid' => $profile->id, 'title' => 'A Release', 'type' => 'single',
            'status' => 'released', 'releaseon' => now()->toDateString(),
        ]);
        $catalogue = Track::create([
            'profileid' => $profile->id, 'title' => 'Real Track', 'titlelang' => 'id',
            'genre' => 1, 'isrc' => 'IDA2599999', 'duration' => 180,
            'primaryartists' => [['name' => 'A']],
        ]);
        $release->tracks()->attach($catalogue->id, ['track_order' => 0]);

        $available = app(\App\V2\Domains\Aggregator\Services\TrackService::class)
            ->getAvailableTracks($profile->user, null, 200, $profile->id);

        $this->assertCount(1, $available, 'only the catalogue track may be offered');
        $this->assertSame($catalogue->id, $available[0]['id']);
        $this->assertSame('track', $available[0]['kind']);
    }

    /**
     * The end-to-end path the service-level tests cannot see: selecting a
     * described recording must survive the payload and both controllers.
     */
    public function test_selecting_a_described_recording_persists_the_link(): void
    {
        // The real scenario: A describes the recording, B reuses it. Same profile
        // twice would trip the duplicate guard, and rightly so.
        $owner = $this->makeProfile('a@example.com');
        $coWriter = $this->makeProfile('b@example.com');
        $sheet = $this->sheet($owner->id, 'SS-000014', ['a@example.com', 'b@example.com']);

        $this->request($owner->id, $sheet->id, 'IDA2500014')
            ->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $record = PublishingTrack::where('isrc', 'IDA2500014')->firstOrFail();

        session()->start();
        $response = $this->actingAs($coWriter->user)
            ->withHeader('X-CSRF-TOKEN', csrf_token())
            ->withHeader('Accept', 'application/json')
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post('/v2/session/publishing', [
                'status' => 'draft',
                'source' => 'established_split',
                'split_sheet_id' => $sheet->id,
                'publishing_track_id' => $record->id,
                'title' => 'Reused Recording',
                'language' => 'id',
                'songwriters' => [
                    ['name' => 'A', 'email' => 'a@example.com', 'role' => 'author', 'share' => 50],
                    ['name' => 'B', 'email' => 'b@example.com', 'role' => 'author', 'share' => 50],
                ],
            ]);

        $response->assertStatus(200);

        // Not looked up by title: the stored recording is the source of truth, so
        // the service overwrites whatever title the payload carried.
        $saved = Publishing::where('profileid', $coWriter->id)->first();
        $this->assertNotNull($saved, 'the draft should have been created');
        $this->assertSame(
            $record->id,
            (int) $saved->publishing_track_id,
            'the chosen recording must reach the database, not be dropped in the payload',
        );
    }

    public function test_a_described_recording_is_not_a_track_row(): void
    {
        $profile = $this->makeProfile();
        $sheet = $this->sheet($profile->id, 'SS-000013');

        $this->request($profile->id, $sheet->id, 'IDA2500013')
            ->forceFill(['status' => 'completed', 'publisher_code' => 'PUB-001'])->save();

        $this->assertSame(0, Track::count(), 'publishing must never write to tracks — ReportService pays on tracks.isrc');
        $this->assertSame(1, PublishingTrack::count());
    }
}
