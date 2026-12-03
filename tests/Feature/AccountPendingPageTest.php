<?php

namespace Tests\Feature;

use App\Models\User\User;
use App\Notifications\Customer\Profile\StatusChanged;
use App\Services\ProfileRevisionService;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountPendingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.ui_locale' => 'id']); // these assertions read the Indonesian page
    }

    private function customer(string $status = 'pending', array $profile = []): User
    {
        $user = User::create(['name' => 'Uji', 'email' => uniqid() . '@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->profile()->create(['firstname' => 'UJI', 'phone' => '6281200000000', 'is_company' => 0, 'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'x', 'bankbranch' => 'x', 'accountname' => 'x', 'accountnumber' => '1', 'status' => $status] + $profile);

        return $user->fresh();
    }

    public function test_pending_user_sees_the_standalone_page_with_the_website_button(): void
    {
        config(['services.whatsapp.url' => 'http://127.0.0.1:9', 'app.website_url' => 'https://www.soundfresh.id']);

        $this->actingAs($this->customer())->get('/pending')->assertOk()
            ->assertSee('Akun Dalam Proses')->assertSee('Verifikasi Data')->assertSee('WhatsApp')
            ->assertSee('href="https://www.soundfresh.id"', false)->assertSee(route('logout'))
            ->assertDontSee('class="sidebar-wrapper"', false);
    }

    public function test_whatsapp_is_not_promised_when_it_cannot_be_sent(): void
    {
        config(['services.whatsapp.url' => null]);

        $this->actingAs($this->customer())->get('/pending')->assertOk()->assertSee('Email')->assertDontSee('WhatsApp');
    }

    public function test_blocked_and_revision_states_keep_their_content(): void
    {
        $this->actingAs($this->customer('blocked', ['reason' => 'Dokumen palsu']))->get('/pending')
            ->assertSee('Dokumen palsu')->assertSee('Diblokir')->assertDontSee('Verifikasi Data');

        $this->actingAs($this->customer('needs_revision', ['revision_items' => ['ktp_data']]))->get('/pending')
            ->assertSee('Data KTP harus sesuai')->assertSee(route('profile.resubmit'))->assertDontSee('Verifikasi Data');
    }

    public function test_verified_user_is_not_kept_on_the_page(): void
    {
        $this->actingAs($this->customer('verified'))->get('/pending')->assertRedirect(route('home'));
    }

    public function test_every_status_change_notifies_the_user_by_app_email_and_whatsapp(): void
    {
        Notification::fake();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-pass']);
        $controller = app(\App\Http\Controllers\Admin\UserStatusController::class);
        $this->actingAs($admin);
        $user = $this->customer();
        $reason = new \Illuminate\Http\Request(['reason' => 'Alasan uji']);

        $controller->block((string) $user->id, $reason);
        $controller->unblock((string) $user->id, $reason);
        $controller->verify((string) $user->id);
        $revised = $this->customer('needs_revision');
        app(ProfileRevisionService::class)->resubmit($revised);

        foreach ([StatusChanged::BLOCKED, StatusChanged::UNBLOCKED, StatusChanged::VERIFIED] as $event) {
            Notification::assertSentTo($user, StatusChanged::class, fn ($n, $channels) => $n->event === $event
                && $channels === [\App\Notifications\Channels\DatabaseChannel::class, 'mail', WhatsAppService::class]);
        }
        Notification::assertSentTo($revised, StatusChanged::class, fn ($n) => $n->event === StatusChanged::RESUBMITTED);
    }

    public function test_a_delivery_failure_does_not_undo_or_fail_the_status_change(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'queue.default' => 'sync']);
        $user = $this->customer();
        $this->actingAs($this->customer('verified'));

        app(\App\Http\Controllers\Admin\UserStatusController::class)->verify((string) $user->id);

        $this->assertSame('verified', $user->profile->fresh()->status);
        $this->assertNotNull(session('success'));
    }

    public function test_status_messages_are_indonesian_whatever_the_actors_language(): void
    {
        app()->setLocale('en');
        $user = $this->customer();

        $active = new StatusChanged(StatusChanged::VERIFIED);
        $revision = new \App\Notifications\Customer\Profile\NeedsRevision($user->profile, ['ktp_data'], 'Cek lagi');

        foreach ([$active, $revision] as $notification) {
            $this->assertSame('id', $notification->locale);
        }
        $this->assertStringContainsString('Akun Kamu Sudah Aktif', $active->toWhatsAppService($user));
        $this->assertStringContainsString('Pendaftaran Perlu Diperbaiki', $revision->toWhatsAppService($user));
        $this->assertStringContainsString('Data KTP harus sesuai', $revision->toWhatsAppService($user));
        app()->setLocale('id'); // the mail template renders under the notification's locale
        $this->assertStringContainsString('Halo!', (string) $active->toMail($user)->render());
        $this->assertSame('Perbarui Profil', $revision->toMail($user)->actionText);
    }
}
