<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Setting;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KpiTargetsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string ...$permissions): User
    {
        $user = User::create(['name' => 'Admin', 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $role = Role::create(['name' => 'R'.uniqid(), 'description' => 'Test']);
        foreach (['admin', 'view-reporting', ...$permissions] as $slug) {
            $role->permissions()->attach(Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 'test'])->id);
        }
        $user->roles()->attach($role);

        return $user;
    }

    public function test_targets_are_saved_compared_and_removed(): void
    {
        $admin = $this->admin('manage-settings');

        $this->actingAs($admin)->post('/admin/analytics/kpi', ['streams' => 1000, 'stuck' => 0, 'pub_penetration' => ''])
            ->assertRedirect()->assertSessionHas('kpi_saved');
        $this->assertSame('1000', Setting::read('kpi.streams'));
        $this->assertSame('0', Setting::read('kpi.stuck'));

        $kpi = $this->actingAs($admin)->get('/admin/analytics')->assertOk()->viewData('kpi');
        $rows = collect($kpi['aggregator'])->keyBy('key');
        $this->assertSame([1000, 0, 'bad'], [$rows['streams']['target'], $rows['streams']['done'], $rows['streams']['level']]);
        $this->assertNotEmpty($rows['streams']['steps']);
        $this->assertSame('good', $rows['stuck']['level']); // nothing held up, target zero
        $this->assertNull($rows['users']['level']);

        $this->actingAs($admin)->post('/admin/analytics/kpi', ['streams' => '']);
        $this->assertNull(Setting::read('kpi.streams'));
    }

    public function test_only_settings_managers_change_targets_and_bad_values_are_rejected(): void
    {
        $this->actingAs($this->admin())->post('/admin/analytics/kpi', ['streams' => 5])->assertForbidden();
        $this->actingAs($this->admin('manage-settings'))->post('/admin/analytics/kpi', ['pub_completion' => 150, 'streams' => -1])
            ->assertSessionHasErrors(['pub_completion', 'streams']);
        $this->assertSame(0, Setting::where('key', 'like', 'kpi.%')->count());
    }
}
