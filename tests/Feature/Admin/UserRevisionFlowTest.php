<?php

namespace Tests\Feature\Admin;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\Profile;
use App\Models\User\User;
use App\Notifications\Admin\User\Registered;
use App\Notifications\Admin\User\Resubmitted;
use App\Notifications\Customer\Profile\NeedsRevision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserRevisionFlowTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithRegistrationCategory(): User
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'Reviewer', 'description' => 'Test']);
        $role->notificationPreferences()->create(['category' => 'registration']);

        // The admin.users.* routes are gated on these.
        foreach (['view-users', 'manage-user-status'] as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => '', 'category' => 'test'],
            );
            $role->permissions()->attach($permission->id);
        }
        $admin->roles()->attach($role);

        return $admin;
    }

    private function pendingUser(): User
    {
        $user = User::factory()->create();
        // userid is not mass-assignable.
        $profile = new Profile([
            'firstname' => 'Test',
            'lastname' => 'User',
            'phone' => '+6281234567890',
            'country' => 'ID',
            'address1' => 'A',
            'city' => 'C',
            'state' => 'S',
            'zip' => '12345',
            'bankname' => 'B',
            'bankbranch' => 'BB',
            'accountname' => 'A',
            'accountnumber' => '1',
            'feature_aggregator' => 1,
            'status' => 'pending',
        ]);
        $profile->userid = $user->id;
        $profile->save();

        return $user;
    }

    public function test_admin_send_back_sets_revision_and_notifies_user(): void
    {
        Notification::fake();
        $admin = $this->adminWithRegistrationCategory();
        $user = $this->pendingUser();

        $this->actingAs($admin)->put(route('admin.users.revision', $user->id), [
            'items' => ['ktp_data', 'bank_not_ewallet'],
            'reason' => 'Please fix',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame('needs_revision', $user->profile->status);
        $this->assertSame(['ktp_data', 'bank_not_ewallet'], $user->profile->revision_items);
        Notification::assertSentTo($user, NeedsRevision::class);
    }

    public function test_user_resubmit_returns_to_pending_and_notifies_admins(): void
    {
        Notification::fake();
        $admin = $this->adminWithRegistrationCategory();
        $user = $this->pendingUser();
        $user->profile->update(['status' => 'needs_revision', 'revision_items' => ['npwp_match']]);

        $this->actingAs($user)->post(route('profile.resubmit'))->assertRedirect();

        $user->refresh();
        $this->assertSame('pending', $user->profile->status);
        $this->assertNull($user->profile->revision_items);
        Notification::assertSentTo($admin, Resubmitted::class);
    }

    public function test_signup_notifies_registration_admins(): void
    {
        Notification::fake();
        Storage::fake('files');
        $admin = $this->adminWithRegistrationCategory();

        $this->post(route('register'), $this->validRegistrationPayload())
            ->assertStatus(201);

        Notification::assertSentTo($admin, Registered::class);
    }

    public function test_admin_can_re_send_a_needs_revision_user(): void
    {
        Notification::fake();
        $admin = $this->adminWithRegistrationCategory();
        $user = $this->pendingUser();
        $user->profile->update(['status' => 'needs_revision', 'revision_items' => ['npwp_match']]);

        $this->actingAs($admin)->put(route('admin.users.revision', $user->id), [
            'items' => ['ktp_data'],
            'reason' => 'Corrected',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame(['ktp_data'], $user->profile->revision_items);
        $this->assertSame('Corrected', $user->profile->reason);
    }

    public function test_verify_clears_revision_items(): void
    {
        $admin = $this->adminWithRegistrationCategory();
        $user = $this->pendingUser();
        $user->profile->update(['status' => 'needs_revision', 'revision_items' => ['npwp_match']]);

        $this->actingAs($admin)->put(route('admin.users.verify', $user->id))->assertRedirect();

        $user->refresh();
        $this->assertSame('verified', $user->profile->status);
        $this->assertNull($user->profile->revision_items);
    }

    public function test_pending_user_cannot_update_full_profile(): void
    {
        $user = $this->pendingUser(); // status = pending

        $this->actingAs($user)
            ->put(route('profile.update', $user->id), $this->validProfilePayload())
            ->assertSessionHasErrors();
    }

    public function test_user_cannot_update_another_users_profile(): void
    {
        $target = $this->pendingUser();
        $target->profile->update(['status' => 'needs_revision']);
        $attacker = $this->pendingUser();

        // Attacker passes the target's {id} in the URL.
        $this->actingAs($attacker)
            ->put(route('profile.update', $target->id), $this->validProfilePayload())
            ->assertSessionHasErrors();

        $target->refresh();
        $this->assertNotSame($this->validProfilePayload()['firstname'], $target->profile->firstname);
    }

    public function test_whatsapp_failure_never_blocks_live_channels(): void
    {
        // An unreachable gateway makes the WhatsApp driver throw.
        putenv('WHATSAPP_API_URL=http://127.0.0.1:9');
        putenv('WHATSAPP_API_TOKEN=test-token');
        putenv('WHATSAPP_API_NUMBER=test-number');

        // send() reads ->profile too, so the fake must carry it.
        $notifiable = (object) ['phone' => '081234567890', 'profile' => null];
        $notification = new class extends \Illuminate\Notifications\Notification {
            public function via($notifiable): array
            {
                return [];
            }

            public function toWhatsAppService($notifiable)
            {
                return 'Message';
            }
        };

        $service = new \App\Services\WhatsAppService();
        // Must not throw (and must not reach the DB): the failure is caught.
        $service->send($notifiable, $notification);

        $this->assertTrue(true);
    }

    /** @return array<string, mixed> */
    private function validProfilePayload(): array
    {
        return [
            'registrationtype' => 'personal',
            'firstname' => 'Creator',
            'lastname' => 'User',
            'phone' => '+6281234567890',
            'ktp_num' => '0000000000000001',
            'address1' => 'Jl. Example',
            'provinceid' => '11',
            'cityid' => '1101',
            'districtid' => '110101',
            'villageid' => '1101011001',
            'zip' => '12345',
            'country' => 'ID',
            'bankname' => 'BCA',
            'bankbranch' => 'Jakarta',
            'accountname' => 'Creator User',
            'accountnumber' => '1234567890',
            'npwppersonal_num' => '000000000000000',
        ];
    }

    /** A decodable, non-blank PNG: validateSignature() rejects headers-only and all-white images. */
    private function signatureDataUri(): string
    {
        $image = imagecreatetruecolor(10, 10); // black, so it differs from the white reference
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    /** @return array<string, mixed> */
    private function validRegistrationPayload(): array
    {
        return [
            'email' => 'creator@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'registrationtype' => 'personal',
            'firstname' => 'Creator',
            'lastname' => 'User',
            'phone' => '+6281234567890',
            'ktp_num' => '0000000000000001',
            'address1' => 'Jl. Example',
            'provinceid' => '11',
            'cityid' => '1101',
            'districtid' => '110101',
            'villageid' => '1101011001',
            'zip' => '12345',
            'country' => 'ID',
            'bankname' => 'BCA',
            'bankbranch' => 'Jakarta',
            'bankaccountname' => 'Creator User',
            'bankaccountnumber' => '1234567890',
            'npwppersonal_num' => '000000000000000',
            'signature' => $this->signatureDataUri(),
            'ktp' => UploadedFile::fake()->image('ktp.jpg'),
            'npwppersonal' => UploadedFile::fake()->image('npwp.jpg'),
        ];
    }
}