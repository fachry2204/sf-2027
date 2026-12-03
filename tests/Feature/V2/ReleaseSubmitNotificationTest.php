<?php

namespace Tests\Feature\V2;

use App\Models\Access\Role;
use App\Models\File;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Notifications\Admin\Release\Submission as AdminReleaseSubmission;
use App\Notifications\Customer\Release\Submitted as CustomerReleaseSubmitted;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Common\Models\Genre;
use App\V2\Domains\Common\Models\Version;
use App\V2\Domains\Publishing\Models\Member;
use App\V2\Domains\Publishing\Models\SplitSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReleaseSubmitNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\SystemSeeder::class);
    }

    private function createProfile(User $user): Profile
    {
        $profile = new Profile([
            'firstname' => 'Creator',
            'lastname' => 'User',
            'phone' => '1234567890',
            'country' => 'ID',
            'address1' => 'Test Address 1',
            'city' => 'Test City',
            'state' => 'Test State',
            'zip' => '12345',
            'bankname' => 'Test Bank',
            'bankbranch' => 'Test Branch',
            'accountname' => 'Test Account',
            'accountnumber' => '1234567890',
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

    /** @return array{version:int, genre:int} */
    private function activeOptionIds(): array
    {
        return [
            'version' => (int) Version::where('is_active', true)->first()->id,
            'genre' => (int) Genre::where('is_active', true)->first()->id,
        ];
    }

    private function linkSplitSheet(Track $track, string $email, int $profileId): void
    {
        $sheet = SplitSheet::create([
            'profileid' => $profileId,
            'title' => $track->title,
            'track_id' => $track->id,
            'internal_number' => 'SS-TEST-' . $track->id,
            'state' => 'open',
        ]);

        Member::create([
            'split_sheet_id' => $sheet->id,
            'name' => 'Creator User',
            'role' => 'author_composer',
            'share' => 100,
            'email' => $email,
        ]);

        $track->split_sheet_id = $sheet->id;
        $track->save();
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

    public function test_submit_dispatches_admin_and_customer_notifications(): void
    {
        Notification::fake();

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
            'duration' => 120,
        ]);
        $release->tracks()->sync([$track->id => ['track_order' => 0]]);

        $this->linkSplitSheet($track, $user->email, $profile->id);

        $this->createFile($release->id, 'App\\Models\\Release', 'cover', $profile->id, 'cover.jpg');
        $this->createFile($release->id, 'App\\Models\\Release', 'ipl', $profile->id, 'license.pdf');
        $this->createFile($track->id, 'App\\Models\\Track', 'full', $profile->id, 'full.wav');
        $this->createFile($track->id, 'App\\Models\\Track', 'trimmed', $profile->id, 'trim.wav');

        $admin = User::factory()->create();
        $role = Role::create(['name' => 'Aggregator Admin', 'description' => 'Aggregator']);
        $role->notificationPreferences()->create(['category' => 'aggregator']);
        $admin->roles()->attach($role->id);

        $response = $this->post("/v2/session/releases/{$release->id}/submit");

        $response->assertStatus(200);

        Notification::assertSentTo($admin, AdminReleaseSubmission::class);
        Notification::assertSentTo($user, CustomerReleaseSubmitted::class);
    }
}
