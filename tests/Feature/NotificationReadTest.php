<?php

namespace Tests\Feature;

use App\Models\User\User;
use App\Notifications\Customer\Profile\StatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationReadTest extends TestCase
{
    use RefreshDatabase;

    private function notifiedUser(): User
    {
        config(['mail.default' => 'array', 'queue.default' => 'sync']);
        $user = User::create(['name' => 'Uji', 'email' => 'notif@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->profile()->create(['firstname' => 'UJI', 'phone' => '', 'is_company' => 0, 'status' => 'verified', 'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'x', 'bankbranch' => 'x', 'accountname' => 'x', 'accountnumber' => '1']);
        // A status notification links to a route that takes no id.
        $user->notify(new StatusChanged(StatusChanged::VERIFIED));

        return $user->fresh();
    }

    public function test_pages_with_the_topbar_render_a_notification_without_a_route_id(): void
    {
        $user = $this->notifiedUser();

        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertSee('Akun Kamu Sudah Aktif')->assertSee('data-id="' . $user->notifications()->first()->id . '"', false);
    }

    public function test_opening_the_notification_page_marks_everything_read_and_clears_the_badge(): void
    {
        $user = $this->notifiedUser();

        $this->actingAs($user)->get('/notification')->assertOk()
            ->assertSee('Akun Kamu Sudah Aktif')->assertDontSee('class="badge-notify"', false);

        $this->assertSame(0, $user->fresh()->unreadNotifications()->count());
    }

    public function test_an_admin_viewing_as_the_user_does_not_consume_their_notifications(): void
    {
        $user = $this->notifiedUser();

        $this->actingAs($user)->withSession(['impersonate' => $user->id])->get('/notification')->assertOk();

        $this->assertSame(1, $user->fresh()->unreadNotifications()->count());
    }
}
