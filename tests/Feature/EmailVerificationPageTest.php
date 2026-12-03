<?php

namespace Tests\Feature;

use App\Models\User\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailVerificationPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.ui_locale' => 'id']); // these assertions read the Indonesian page
    }

    private function pendingUser(): User
    {
        return User::create(['name' => 'Uji', 'email' => 'pending@example.test', 'password' => 'secret-pass']);
    }

    public function test_page_shows_the_address_and_sends_only_once_per_session(): void
    {
        Notification::fake();
        $user = $this->pendingUser();

        $this->actingAs($user)->get('/email/verify')->assertOk()
            ->assertSee('pending@example.test')->assertSee('Verifikasi Email Kamu');
        $this->get('/email/verify')->assertOk();

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_resend_succeeds_then_is_rate_limited_with_a_wait_time(): void
    {
        Notification::fake();
        $this->actingAs($this->pendingUser());

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/email/resend')->assertStatus(202);
        }

        $this->postJson('/email/resend')->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_a_failed_send_is_reported_on_the_page_and_retried_next_visit(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->actingAs($this->pendingUser())->get('/email/verify')->assertOk()
            ->assertSee('Email belum berhasil dikirim')->assertDontSee('Kami telah mengirimkan');
        $this->assertNull(session('verification_sent'));
    }

    public function test_verified_user_is_redirected(): void
    {
        $user = $this->pendingUser();
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($user)->get('/email/verify')->assertRedirect('/');
    }
}
