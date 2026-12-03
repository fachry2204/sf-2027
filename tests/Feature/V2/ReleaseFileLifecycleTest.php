<?php

namespace Tests\Feature\V2;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use App\Models\User\User;
use App\Models\File;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Common\Models\Version;
use App\V2\Domains\Common\Models\Genre;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\Member;

class ReleaseFileLifecycleTest extends TestCase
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

    public function test_cover_store_then_noop_then_delete(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        // Store: cover + thumbnail File rows are created with the owner's profileid.
        $response = $this->post('/v2/session/releases', [
            'title' => 'Cover Lifecycle',
            'status' => 'draft',
            'type' => 'single',
            'cover' => UploadedFile::fake()->image('cover.jpg', 3000, 3000),
        ]);
        $response->assertStatus(200);
        $id = $response->json('id');
        $this->assertDatabaseHas('filestorage', ['owner_id' => $id, 'type' => 'cover', 'profileid' => $profile->id]);
        $this->assertDatabaseHas('filestorage', ['owner_id' => $id, 'type' => 'thumbnail', 'profileid' => $profile->id]);

        // No-op: persisted url present, no new file → row count unchanged.
        $before = File::where('owner_id', $id)->count();
        $response = $this->put("/v2/session/releases/{$id}", [
            'title' => 'Cover Lifecycle',
            'status' => 'draft',
            'type' => 'single',
            'cover_url' => $response->json('cover.url'),
        ]);
        $response->assertStatus(200);
        $this->assertSame($before, File::where('owner_id', $id)->count());

        // Delete: empty persisted url → cover + thumbnail rows removed.
        $response = $this->put("/v2/session/releases/{$id}", [
            'title' => 'Cover Lifecycle',
            'status' => 'draft',
            'type' => 'single',
            'cover_url' => '',
        ]);
        $response->assertStatus(200);
        $this->assertDatabaseMissing('filestorage', ['owner_id' => $id, 'type' => 'cover']);
        $this->assertDatabaseMissing('filestorage', ['owner_id' => $id, 'type' => 'thumbnail']);
    }

    public function test_form_serializes_cover_and_ipl_as_name_size_url(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Serialize Me', 'status' => 'draft', 'type' => 'single',
        ]);

        File::create([
            'disk' => 'local', 'identifier' => 'covers/abc.jpeg', 'original_name' => 'cover.jpg',
            'mime_type' => 'image/jpeg', 'size' => 1, 'type' => 'cover',
            'owner_id' => $release->id, 'owner_type' => 'App\\Models\\Release', 'profileid' => $profile->id,
        ]);

        $response = $this->get("/v2/session/releases/{$release->id}/form");

        $response->assertStatus(200)
            ->assertJsonPath('release.cover.name', 'cover.jpg')
            ->assertJsonPath('release.cover.size', 1)
            ->assertJsonPath('release.ipl.name', '')
            ->assertJsonStructure(['release' => ['cover' => ['name', 'size', 'url'], 'ipl' => ['name', 'size', 'url']]]);
    }

    private function createFile(int $ownerId, string $ownerType, string $type, int $profileId, string $name = 'file.bin'): File
    {
        return File::create([
            'disk' => 'local',
            'identifier' => 'files/' . bin2hex(random_bytes(4)) . '.bin',
            'original_name' => $name,
            'mime_type' => 'application/octet-stream',
            'size' => 1,
            'type' => $type,
            'owner_id' => $ownerId,
            'owner_type' => $ownerType,
            'profileid' => $profileId,
        ]);
    }

    private function activeOptionIds(): array
    {
        return [
            'version' => (int) Version::where('is_active', true)->first()->id,
            'genre' => (int) Genre::where('is_active', true)->first()->id,
        ];
    }

    public function test_submit_passes_for_complete_release(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $ids = $this->activeOptionIds();

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Complete Single',
            'titlelang' => 'id',
            'recordlabel' => 'Test Label',
            'type' => 'single',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'primaryartists' => [['name' => 'Artist', 'social' => 'https://instagram.com/artist']],
            'released' => false,
            'releaseon' => now()->addDays(15)->format('Y-m-d'),
            'status' => 'draft',
        ]);

        $track = $release->tracks()->create([
            'profileid' => $profile->id,
            'title' => 'Complete Single',
            'titlelang' => 'id',
            'version' => $ids['version'],
            'genre' => $ids['genre'],
            'instrumental' => false,
            'lyrics' => 'lyrics',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'primaryartists' => [['name' => 'Artist', 'social' => 'https://instagram.com/artist']],
            'songwriters' => [['name' => 'A', 'role' => 'author_composer', 'share' => 100]],
            'duration' => 120,
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $sheet = SplitSheet::create([
            'profileid' => $profile->id,
            'title' => 'Complete Single',
            'track_id' => $track->id,
            'internal_number' => 'SS-TEST-' . $track->id,
            'state' => 'open',
        ]);
        Member::create([
            'split_sheet_id' => $sheet->id,
            'name' => 'Creator User',
            'role' => 'author_composer',
            'share' => 100,
            'email' => $user->email,
        ]);
        $track->split_sheet_id = $sheet->id;
        $track->save();

        $this->createFile($release->id, 'App\\Models\\Release', 'cover', $profile->id, 'cover.jpg');
        $this->createFile($release->id, 'App\\Models\\Release', 'ipl', $profile->id, 'license.pdf');
        $this->createFile($track->id, 'App\\Models\\Track', 'full', $profile->id, 'full.wav');
        $this->createFile($track->id, 'App\\Models\\Track', 'trimmed', $profile->id, 'trim.wav');

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $response->assertStatus(200);
        $this->assertDatabaseHas('releases', ['id' => $release->id, 'status' => 'pending']);
    }

    public function test_ipl_deleted_when_url_cleared(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $versionId = (int) Version::where('is_active', true)->first()->id;

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'IPL Delete',
            'status' => 'draft',
            'type' => 'single',
            'version' => $versionId,
        ]);

        $this->createFile($release->id, 'App\\Models\\Release', 'ipl', $profile->id, 'license.pdf');

        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'IPL Delete',
            'status' => 'draft',
            'type' => 'single',
            'version' => $versionId,
            'ipl_url' => '',
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseMissing('filestorage', ['owner_id' => $release->id, 'type' => 'ipl']);
    }

    public function test_audio_file_deleted_when_url_cleared(): void
    {
        $user = User::factory()->create();
        $profile = $this->createProfile($user);
        $this->actingAsUser($user);

        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Audio Delete',
            'status' => 'draft',
            'type' => 'album',
        ]);

        $track = $release->tracks()->create([
            'title' => 'A',
            'profileid' => $profile->id,
            'instrumental' => false,
            'lyrics' => 'x',
            'lyriclang' => 'id',
            'explicit' => 'non-explicit',
            'duration' => 120,
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $this->createFile($track->id, 'App\\Models\\Track', 'full', $profile->id, 'full.wav');
        $this->createFile($track->id, 'App\\Models\\Track', 'trimmed', $profile->id, 'trim.wav');

        $response = $this->put("/v2/session/releases/{$release->id}", [
            'title' => 'Audio Delete',
            'status' => 'draft',
            'type' => 'album',
            'tracks' => json_encode([[
                'id' => $track->id,
                'title' => 'A',
                'instrumental' => false,
                'lyrics' => 'x',
                'lyriclang' => 'id',
                'explicit' => 'non-explicit',
                'duration' => 120,
                'fullAudio' => ['temp' => '', 'url' => '', 'name' => '', 'duration' => 0],
                'trimmedAudio' => ['temp' => '', 'url' => '', 'name' => '', 'duration' => 0],
                'order' => 0,
            ]]),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseMissing('filestorage', ['owner_id' => $track->id, 'type' => 'full']);
        $this->assertDatabaseMissing('filestorage', ['owner_id' => $track->id, 'type' => 'trimmed']);
    }
}
