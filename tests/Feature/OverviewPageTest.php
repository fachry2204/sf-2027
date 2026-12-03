<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Release;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OverviewPageTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name, array $permissions = []): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid() . '@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->profile()->create(['firstname' => $name, 'phone' => '', 'is_company' => 0, 'status' => 'verified', 'feature_aggregator' => 1,
            'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'x', 'bankbranch' => 'x', 'accountname' => 'x', 'accountnumber' => '1']);
        if ($permissions) {
            $role = Role::create(['name' => 'Role ' . $name, 'description' => 'x']);
            foreach ($permissions as $slug) {
                $role->permissions()->attach(Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'description' => '', 'category' => 't'])->id);
            }
            $user->roles()->attach($role);
        }

        return $user->fresh();
    }

    private function catalogue(User $owner, string $title, string $status, int $streams): void
    {
        $profile = $owner->profile->id;
        Release::create(['profileid' => $profile, 'title' => $title, 'type' => 'single', 'status' => $status]);
        DB::table('report_aggregate_monthly')->insert(['profileid' => $profile, 'reporting_month' => '2026-06-01', 'sales_month' => '2026-03-01', 'quantity' => $streams, 'client_rupiah_exact' => $streams * 2]);
    }

    public function test_an_artist_sees_only_their_own_figures(): void
    {
        $mine = $this->user('SAYA');
        $this->catalogue($mine, 'Lagu Saya', 'released', 1234);
        $this->catalogue($this->user('LAIN'), 'Lagu Orang Lain', 'released', 7000);

        $this->actingAs($mine)->get('/overview')->assertOk()
            ->assertSee('Selamat datang kembali')->assertSee('Lagu Saya')->assertSee('1.234')
            ->assertDontSee('Lagu Orang Lain')->assertDontSee('8.234')->assertDontSee('Total Artis');
    }

    public function test_reporting_staff_see_platform_figures_within_their_permissions(): void
    {
        $this->catalogue($this->user('SATU'), 'Lagu Terbit', 'released', 1234);
        $this->catalogue($this->user('DUA'), 'Lagu Antre', 'pending', 7000);

        $full = $this->user('ADMIN', ['view-reporting', 'view-releases', 'view-releases-all', 'view-users']);
        $this->actingAs($full)->get('/overview')->assertOk()
            ->assertSee('8.234')->assertSee('Total Artis')->assertSee('Lagu Terbit')->assertSee('Lagu Antre')->assertSee('menunggu ditinjau');

        $limited = $this->user('MITRA', ['view-reporting', 'view-releases']);
        $this->actingAs($limited)->get('/overview?releases=processing')->assertOk()
            ->assertDontSee('Lagu Antre')->assertDontSee('menunggu ditinjau')->assertDontSee('Total Artis');
    }

    public function test_staff_without_reporting_access_get_their_own_overview(): void
    {
        $this->catalogue($this->user('LAIN'), 'Lagu Orang Lain', 'released', 7000);

        $this->actingAs($this->user('STAF', ['view-releases']))->get('/overview')->assertOk()
            ->assertDontSee('Lagu Orang Lain')->assertDontSee('7.000')->assertSee('Belum ada rilis');
    }

    public function test_the_chart_has_one_point_per_month_for_the_last_six_months(): void
    {
        $user = $this->user('GRAFIK');
        $dates = ['2025-06-01', '2025-07-01', '2025-08-01', '2025-09-01', '2025-10-01', '2025-11-01', '2025-12-01', '2026-01-01', '2026-01-02', '2026-01-03'];
        foreach ($dates as $i => $date) {
            DB::table('report_aggregate_monthly')->insert(['profileid' => $user->profile->id, 'reporting_month' => '2026-06-01', 'sales_month' => $date, 'quantity' => 10 + $i, 'client_rupiah_exact' => 1]);
        }

        $chart = $this->actingAs($user)->get('/overview')->assertOk()->viewData('chart');

        $this->assertCount(6, $chart['labels']);
        $this->assertSame($chart['labels']->unique()->count(), 6);
        $this->assertSame(17 + 18 + 19, $chart['streams']->last());
    }
}
