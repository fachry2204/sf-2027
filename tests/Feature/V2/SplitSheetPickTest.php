<?php

namespace Tests\Feature\V2;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\Member;

class SplitSheetPickTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\SystemSeeder::class);
    }

    private function createProfile(User $user): \App\Models\User\Profile
    {
        $profile = new \App\Models\User\Profile([
            'firstname' => 'Creator', 'lastname' => 'User',
            'phone' => '1234567890', 'country' => 'ID',
            'address1' => 'A', 'city' => 'C', 'state' => 'S',
            'zip' => '12345', 'bankname' => 'B', 'bankbranch' => 'BB',
            'accountname' => 'A', 'accountnumber' => '1',
            'feature_aggregator' => 1, 'status' => 'verified',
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

    private function makeSheet(int $profileId, string $title = 'My Split', string $state = 'open'): SplitSheet
    {
        return SplitSheet::create([
            'profileid' => $profileId,
            'title' => $title,
            'internal_number' => 'SS-001',
            'state' => $state,
        ]);
    }

    private function addMember(SplitSheet $sheet, string $email, string $name = 'Member'): Member
    {
        return Member::create([
            'split_sheet_id' => $sheet->id,
            'name' => $name,
            'role' => 'author',
            'share' => 50,
            'email' => $email,
        ]);
    }

    private function makeTrack(int $profileId, ?int $sheetId = null, string $title = 'Song'): Track
    {
        return Track::create([
            'profileid' => $profileId,
            'title' => $title,
            'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist']],
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'isrc' => 'IDAAA2600001',
            'iswc' => 'T0000000001',
            'duration' => 210,
            'split_sheet_id' => $sheetId,
        ]);
    }

    public function test_creator_sees_sheet_with_members(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, $user->email);

        $response = $this->get('/v2/session/publishing/split-sheets');

        $response->assertStatus(200);
        $item = $response->json('data.0');
        $this->assertSame('My Split', $item['label']);
        $this->assertSame('SS-001', $item['reference']);
        $this->assertSame('open', $item['state']);
        $this->assertFalse($item['editable']);      // only a ready sheet is editable in publishing
        $this->assertFalse($item['selectable']);   // open is track-owned, not reusable
        $this->assertCount(1, $item['members']);
        $this->assertSame($user->email, $item['members'][0]['email']);
    }

    public function test_member_by_email_can_access_sheet(): void
    {
        $creator = User::factory()->create();
        $creatorProfile = $this->createProfile($creator);

        $member = User::factory()->create(['email' => 'member@example.com']);
        $this->createProfile($member);
        $this->actingAsUser($member);

        $sheet = $this->makeSheet($creatorProfile->id);
        $this->addMember($sheet, 'member@example.com');

        $response = $this->get('/v2/session/publishing/split-sheets');
        $response->assertJsonCount(1, 'data');
        $this->assertSame('My Split', $response->json('data.0.label'));
    }

    public function test_non_member_sees_no_sheets(): void
    {
        $creator = User::factory()->create();
        $creatorProfile = $this->createProfile($creator);

        $stranger = User::factory()->create(['email' => 'stranger@example.com']);
        $this->createProfile($stranger);
        $this->actingAsUser($stranger);

        $sheet = $this->makeSheet($creatorProfile->id);
        $this->addMember($sheet, 'other@example.com');

        $response = $this->get('/v2/session/publishing/split-sheets');
        $response->assertJsonCount(0, 'data');
    }

    public function test_associated_tracks_are_tracks_using_the_sheet(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, $user->email);
        $track = $this->makeTrack($profile->id, $sheet->id, 'Song A');

        $response = $this->get('/v2/session/publishing/split-sheets');

        $this->assertCount(1, $response->json('data.0.associatedTracks'));
        $this->assertSame('Song A', $response->json('data.0.associatedTracks.0.title'));
        $this->assertSame((int) $track->id, $response->json('data.0.associatedTracks.0.id'));
    }

    public function test_release_persists_split_sheet_id_and_roundtrips(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = $this->makeSheet($profile->id);
        $this->addMember($sheet, $user->email);

        $response = $this->post('/v2/session/releases', [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                [
                    'title' => 'Track One',
                    'isrc' => 'IDAAA2600001',
                    'iswc' => 'T0000000001',
                    'duration' => 120,
                    'instrumental' => false,
                    'lyrics' => 'x',
                    'lyriclang' => 'id',
                    'explicit' => 'non-explicit',
                    'split_sheet_id' => $sheet->id,
                    'order' => 0,
                ],
            ]),
        ]);

        $response->assertStatus(200);
        $track = Track::where('title', 'Track One')->firstOrFail();
        $this->assertSame($sheet->id, (int) $track->split_sheet_id);

        // Reload the form — split_sheet_id must round-trip.
        $release = Release::where('title', 'Compilation')->firstOrFail();
        $form = $this->get("/v2/session/releases/{$release->id}/form");
        $form->assertStatus(200);
        $this->assertSame($sheet->id, $form->json('release.tracks.0.splitSheetId'));
    }

    public function test_ready_is_owner_editable_and_established_needs_membership(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $this->makeSheet($profile->id, 'Ready', 'ready');
        $established = $this->makeSheet($profile->id, 'Established', 'established');
        $this->addMember($established, $user->email);

        $response = $this->get('/v2/session/publishing/split-sheets');

        $data = collect($response->json('data'))->keyBy('label');
        // Ready: selectable and editable by its owner, even without being a member.
        $this->assertTrue($data['Ready']['selectable']);
        $this->assertTrue($data['Ready']['editable']);
        // Established: selectable only by a member, and never editable.
        $this->assertTrue($data['Established']['selectable']);
        $this->assertFalse($data['Established']['editable']);
    }

    public function test_ready_sheet_is_selectable_by_a_member_who_is_not_the_owner(): void
    {
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);
        $sheet = $this->makeSheet($ownerProfile->id, 'Ready', 'ready');

        $member = User::factory()->create(['email' => 'member@example.com']);
        $this->createProfile($member);
        $this->addMember($sheet, 'member@example.com');
        $this->actingAsUser($member);

        $response = $this->get('/v2/session/publishing/split-sheets');
        $item = $response->json('data.0');
        $this->assertTrue($item['selectable']);
        // A member (not the owner) may use the sheet but not change its list.
        $this->assertFalse($item['editable']);
    }

    public function test_foreign_sheet_is_rejected_on_save(): void
    {
        $owner = User::factory()->create();
        $ownerProfile = $this->createProfile($owner);
        $this->actingAsUser($owner);

        $other = User::factory()->create();
        $otherProfile = $this->createProfile($other);
        $foreignSheet = $this->makeSheet($otherProfile->id);

        $response = $this->post('/v2/session/releases', [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([
                [
                    'title' => 'Track One',
                    'isrc' => 'IDAAA2600001',
                    'iswc' => 'T0000000001',
                    'duration' => 120,
                    'instrumental' => false,
                    'lyrics' => 'x',
                    'lyriclang' => 'id',
                    'explicit' => 'non-explicit',
                    'split_sheet_id' => $foreignSheet->id,
                    'order' => 0,
                ],
            ]),
        ]);

        $response->assertStatus(422);
        $this->assertSame(
            'The selected split sheet is not available.',
            $response->json('errors')['tracks.0.split_sheet_id'][0]
        );
        $this->assertDatabaseMissing('tracks', ['title' => 'Track One']);
    }

    public function test_orphan_open_sheet_deleted_established_survives(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $openSheet = $this->makeSheet($profile->id, 'Open', 'open');
        $establishedSheet = $this->makeSheet($profile->id, 'Established', 'established');
        $this->addMember($openSheet, $user->email);

        $openTrack = $this->makeTrack($profile->id, $openSheet->id, 'Open Song');
        $establishedTrack = $this->makeTrack($profile->id, $establishedSheet->id, 'Established Song');

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Compilation', 'status' => 'draft', 'type' => 'album',
        ]);
        $release->tracks()->attach([
            $openTrack->id => ['track_order' => 0],
            $establishedTrack->id => ['track_order' => 1],
        ]);

        // Remove BOTH tracks → open sheet orphaned (deleted), established survives.
        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([]),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseMissing('split_sheets', ['id' => $openSheet->id]);
        $this->assertDatabaseHas('split_sheets', ['id' => $establishedSheet->id]);
    }

    public function test_established_sheet_excluded_when_not_member(): void
    {
        $creator = User::factory()->create();
        $creatorProfile = $this->createProfile($creator);

        $sheet = $this->makeSheet($creatorProfile->id, 'Established', 'established');
        $this->addMember($sheet, 'someone@example.com');

        $stranger = User::factory()->create(['email' => 'stranger@example.com']);
        $this->createProfile($stranger);
        $this->actingAsUser($stranger);

        $response = $this->get('/v2/session/publishing/split-sheets');
        $response->assertJsonCount(0, 'data');
    }
}
