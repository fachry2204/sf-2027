<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Setting;
use App\Models\User\User;
use App\Services\IntegrationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IntegrationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $permission = 'manage-settings'): User
    {
        $user = User::create(['name' => 'Admin', 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::create(['name' => 'R'.uniqid(), 'description' => 'Test']);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => $permission], ['name' => $permission, 'description' => '', 'category' => 'test'])->id);
        $user->roles()->attach($role);

        return $user;
    }

    public function test_only_manage_settings_can_open(): void
    {
        $this->actingAs($this->admin('view-reporting'))->get('/admin/settings')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/settings')->assertOk()->assertSee('FTP WD Cloud');
    }

    public function test_save_requires_current_password(): void
    {
        $this->actingAs($this->admin())->post('/admin/settings/ftp', ['host' => 'nas.local', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');
        $this->assertNull(Setting::read('ftp.host'));
    }

    public function test_secret_is_encrypted_hidden_and_kept_when_blank(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/settings/ftp', ['host' => 'nas.local', 'port' => 21, 'password' => 'Sup3r-Secret', 'ssl' => '1', 'passive' => '0', 'current_password' => 'secret-pass'])
            ->assertSessionHasNoErrors();

        $raw = DB::table('app_settings')->where('key', 'ftp.password')->value('value');
        $this->assertNotSame('Sup3r-Secret', $raw);
        $this->assertSame('Sup3r-Secret', Crypt::decryptString($raw));

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertDontSee('Sup3r-Secret')->assertSee('nas.local');

        // Blank password keeps the stored one.
        $this->actingAs($admin)->post('/admin/settings/ftp', ['host' => 'nas2.local', 'password' => '', 'ssl' => '1', 'passive' => '0', 'current_password' => 'secret-pass']);
        $this->assertSame('Sup3r-Secret', app(IntegrationSettings::class)->values('ftp')['password']);
        $this->assertSame('nas2.local', Setting::read('ftp.host'));

        // Explicit removal clears it.
        $this->actingAs($admin)->post('/admin/settings/ftp', ['remove_secret' => '1', 'ssl' => '1', 'passive' => '0', 'current_password' => 'secret-pass']);
        $this->assertNull(app(IntegrationSettings::class)->values('ftp')['password']);
    }

    public function test_apply_overrides_config_and_blank_falls_back_to_env(): void
    {
        config(['filesystems.disks.ftp.username' => 'from-env', 'mail.default' => 'array']);
        $s = app(IntegrationSettings::class);
        $s->save('ftp', ['host' => 'nas.local', 'port' => '2121', 'password' => 'pw', 'ssl' => false, 'passive' => true]);
        $s->save('mail', ['host' => 'smtp.gmail.com', 'port' => '587', 'password' => 'app-pass']);
        $s->save('wa', ['url' => 'https://wa.example.test', 'token' => 'tok', 'verify_ssl' => false]);
        $s->apply();

        $this->assertSame('nas.local', config('filesystems.disks.ftp.host'));
        $this->assertSame(2121, config('filesystems.disks.ftp.port'));
        $this->assertSame('pw', config('filesystems.disks.ftp.password'));
        $this->assertFalse(config('filesystems.disks.ftp.ssl'));
        $this->assertSame('from-env', config('filesystems.disks.ftp.username'));
        $this->assertSame('smtp.gmail.com', config('mail.mailers.smtp.host'));
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('tok', config('services.whatsapp.token'));
        $this->assertFalse(config('services.whatsapp.verify_ssl'));
    }

    public function test_log_never_contains_secret(): void
    {
        $this->actingAs($this->admin())->post('/admin/settings/mail', ['host' => 'smtp.gmail.com', 'password' => 'Log-Leak-Check', 'current_password' => 'secret-pass']);
        $this->assertSame(0, DB::table('logs')->where('context', 'like', '%Log-Leak-Check%')->orWhere('message', 'like', '%Log-Leak-Check%')->count());
    }

    public function test_ftp_test_uses_form_values_without_saving(): void
    {
        // Unreachable port: the test must fail cleanly, keep the typed host, and save nothing.
        config(['filesystems.disks.ftp.timeout' => 2]);
        $this->actingAs($this->admin())->post('/admin/settings/ftp/test', ['host' => '127.0.0.1', 'port' => 1, 'password' => 'typed-secret', 'ssl' => '0', 'passive' => '1'])
            ->assertSessionHas('test_error')->assertSessionHasInput('host', '127.0.0.1')->assertSessionMissing('_old_input.password');
        $this->assertNull(Setting::read('ftp.host'));
    }

    public function test_invalid_input_rejected(): void
    {
        $this->actingAs($this->admin())->post('/admin/settings/ftp', ['host' => 'ftp://x', 'root' => '../etc', 'current_password' => 'secret-pass'])
            ->assertSessionHasErrors(['host', 'root']);
        $this->actingAs($this->admin())->post('/admin/settings/other', [])->assertNotFound();
    }
}
