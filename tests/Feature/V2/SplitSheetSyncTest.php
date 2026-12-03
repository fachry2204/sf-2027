<?php

namespace Tests\Feature\V2;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\Member;

class SplitSheetSyncTest extends TestCase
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

    private function rosterPayload(): array
    {
        return [
            ['name' => 'Alice', 'role' => 'author', 'share' => 60, 'email' => 'alice@example.com'],
            ['name' => 'Bob', 'role' => 'composer', 'share' => 40, 'email' => 'bob@example.com'],
        ];
    }

    private function saveRelease(array $tracks, User $user): \Illuminate\Testing\TestResponse
    {
        return $this->post('/v2/session/releases', [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode($tracks),
        ]);
    }

    private function makeTrackPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Track One',
            'isrc' => 'IDAAA2600001',
            'iswc' => 'T0000000001',
            'duration' => 120,
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'songwriters' => $this->rosterPayload(),
            'order' => 0,
        ], $overrides);
    }

    public function test_create_on_save_creates_sheet_and_links_track(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $response = $this->saveRelease([$this->makeTrackPayload()], $user);
        $response->assertStatus(200);

        $track = Track::where('title', 'Track One')->firstOrFail();
        $this->assertNotNull($track->split_sheet_id);

        $sheet = SplitSheet::find($track->split_sheet_id);
        $this->assertSame('open', $sheet->state);
        $this->assertSame('Track One', $sheet->title);
        $this->assertSame($profile->id, (int) $sheet->profileid);
        $this->assertSame(2, $sheet->members()->count());

        // songwriters JSON is NOT populated for the new track.
        $this->assertNull($track->songwriters);
    }

    public function test_edit_syncs_open_sheet_members_no_duplicate(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $this->saveRelease([$this->makeTrackPayload()], $user);
        $track = Track::where('title', 'Track One')->firstOrFail();
        $sheetId = $track->split_sheet_id;

        // Edit: change the roster (Alice 60→50, add Carol). The frontend always
        // sends split_sheet_id back on edit, so the payload must carry it too.
        $edited = $this->makeTrackPayload([
            'id' => $track->id,
            'split_sheet_id' => $sheetId,
            'songwriters' => [
                ['name' => 'Alice', 'role' => 'author', 'share' => 50, 'email' => 'alice@example.com'],
                ['name' => 'Carol', 'role' => 'composer', 'share' => 50, 'email' => 'carol@example.com'],
            ],
        ]);

        $release = Release::where('title', 'Compilation')->firstOrFail();
        $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([$edited]),
        ])->assertStatus(200);

        // Same sheet, members synced to the new roster.
        $sheet = SplitSheet::find($sheetId);
        $this->assertNotNull($sheet);
        $this->assertSame(1, SplitSheet::count());
        $this->assertSame(2, $sheet->members()->count());
        $this->assertSame('Carol', $sheet->members()->where('name', 'Carol')->first()->name);
        $this->assertNull($sheet->members()->where('name', 'Bob')->first());
    }

    public function test_established_sheet_is_immutable_on_save(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $sheet = SplitSheet::create([
            'profileid' => $profile->id,
            'title' => 'Established',
            'internal_number' => 'SS-999',
            'state' => 'established',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id,
            'name' => 'Original', 'role' => 'author', 'share' => 100, 'email' => 'orig@example.com',
        ]);

        $track = Track::create([
            'profileid' => $profile->id,
            'title' => 'Track One', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist']],
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'isrc' => 'IDAAA2600001',
            'duration' => 120, 'split_sheet_id' => $sheet->id,
        ]);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Compilation', 'status' => 'draft', 'type' => 'album',
        ]);
        $release->tracks()->attach($track->id, ['track_order' => 0]);

        // Save with a DIFFERENT roster — the established sheet must not change.
        $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Compilation',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([$this->makeTrackPayload(['id' => $track->id, 'split_sheet_id' => $sheet->id])]),
        ])->assertStatus(200);

        $this->assertSame(1, $sheet->members()->count());
        $this->assertSame('Original', $sheet->members()->first()->name);
    }

    public function test_reload_roundtrips_roster_from_sheet(): void
    {
        $user = User::factory()->create();
        $this->createProfile($user);
        $this->actingAsUser($user);

        $this->saveRelease([$this->makeTrackPayload()], $user);
        $track = Track::where('title', 'Track One')->firstOrFail();
        $release = Release::where('title', 'Compilation')->firstOrFail();

        $form = $this->get("/v2/session/releases/{$release->id}/form");
        $form->assertStatus(200);
        $roster = $form->json('release.tracks.0.songwriters');
        $this->assertCount(2, $roster);
        $this->assertSame('Alice', $roster[0]['name']);
        $this->assertSame(60, $roster[0]['share']);   // JSON number, not 60.0
    }

    public function test_attached_existing_track_does_not_create_sheet(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        // A catalog track (the "existing track" source).
        $catalog = Track::create([
            'profileid' => $profile->id,
            'title' => 'Catalog Song', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist']],
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'isrc' => 'IDAAA2600001',
            'duration' => 120,
        ]);

        $this->saveRelease([[
            'isExisting' => true,
            'existingTrackId' => $catalog->id,
            'songwriters' => $this->rosterPayload(),
            'order' => 0,
        ]], $user)->assertStatus(200);

        // No new sheet created; the attached track keeps its (null) sheet.
        $this->assertSame(0, SplitSheet::count());
        $this->assertNull($catalog->fresh()->split_sheet_id);
    }

    public function test_referenced_existing_sheet_members_are_not_wiped_on_save(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        // An established sheet owned by ANOTHER track, with real members.
        $owner = Track::create([
            'profileid' => $profile->id,
            'title' => 'Owner Track', 'titlelang' => 'id',
            'primaryartists' => [['name' => 'Artist']],
            'instrumental' => false, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'isrc' => 'IDAAA2600002',
            'duration' => 120,
        ]);
        $sheet = SplitSheet::create([
            'profileid' => $profile->id,
            'title' => 'Shared Sheet',
            'internal_number' => 'SS-888',
            'track_id' => $owner->id,
            'state' => 'ready',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id,
            'name' => 'Alice', 'role' => 'author', 'share' => 60, 'email' => 'alice@example.com',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id,
            'name' => 'Bob', 'role' => 'composer', 'share' => 40, 'email' => 'bob@example.com',
        ]);

        // A NEW release track references that sheet (share-by-reference) and sends
        // an EMPTY songwriters array — exactly what the frontend does when the
        // user picks an existing sheet in read-only mode.
        $this->saveRelease([$this->makeTrackPayload([
            'split_sheet_id' => $sheet->id,
            'songwriters' => [],
        ])], $user)->assertStatus(200);

        // The shared sheet's members must survive the save.
        $this->assertSame(2, $sheet->members()->count());
        $this->assertSame('Alice', $sheet->members()->where('name', 'Alice')->first()->name);
        $this->assertSame('Bob', $sheet->members()->where('name', 'Bob')->first()->name);
    }

    public function test_backcompat_seeder_migrates_songwriters_json(): void
    {
        // A legacy track with single-encoded songwriters JSON and no sheet.
        // Inserted raw (not via the v2 model) because the model's array cast
        // would double-encode — legacy rows are single-encoded like v1 wrote.
        $legacyId = \DB::table('tracks')->insertGetId([
            'profileid' => null,
            'title' => 'Legacy', 'titlelang' => 'id',
            'primaryartists' => json_encode([['name' => 'Artist']]),
            'instrumental' => 0, 'lyrics' => 'x', 'lyriclang' => 'id',
            'explicit' => 'non-explicit', 'isrc' => 'IDAAA2600001',
            'duration' => 120,
            'songwriters' => json_encode([
                ['name' => 'Old Writer', 'role' => 'author', 'share' => 100, 'email' => 'old@example.com'],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Run the backfill migration logic directly (it's a migration; run its up()).
        $migration = require database_path('migrations/2026_08_18_100004_backfill_tracks_songwriters_to_split_sheets.php');
        $migration->up();

        $track = \App\V2\Domains\Aggregator\Models\Track::find($legacyId);
        $this->assertNotNull($track->split_sheet_id);
        $sheet = SplitSheet::find($track->split_sheet_id);
        $this->assertSame('open', $sheet->state);
        $this->assertSame(1, $sheet->members()->count());
        $this->assertSame('Old Writer', $sheet->members()->first()->name);
    }
}
