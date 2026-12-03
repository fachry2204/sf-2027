<?php

namespace Tests\Feature\Admin;

use App\Models\Access\Role;
use App\Models\Release;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Notifications\Admin\Release\Submission as AdminReleaseSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationRoutingTest extends TestCase
{
    use RefreshDatabase;

    private function userWithCategory(string $category): User
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => "Role {$category}", 'description' => 'Test']);
        $role->notificationPreferences()->create(['category' => $category]);
        $user->roles()->attach($role);

        return $user;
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

    public function test_dispatch_reaches_only_matching_category(): void
    {
        Notification::fake();

        $aggregatorUser = $this->userWithCategory('aggregator');
        $publishingUser = $this->userWithCategory('publishing');

        $profile = $this->createProfile($aggregatorUser);
        $release = Release::create([
            'profileid' => $profile->id,
            'title' => 'Test Release',
            'type' => 'single',
            'status' => 'pending',
        ]);

        Notification::send(
            User::getByNotificationCategory('aggregator'),
            new AdminReleaseSubmission($release)
        );

        Notification::assertSentTo($aggregatorUser, AdminReleaseSubmission::class);
        Notification::assertNotSentTo($publishingUser, AdminReleaseSubmission::class);
    }
}
