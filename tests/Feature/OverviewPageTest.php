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

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.ui_locale' => 'id']); // these assertions read the Indonesian page
    }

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
        $this->actingAs($full)->get('/admin')->assertOk()
            ->assertSee('8.234')->assertSee('Total Artis')->assertSee('Lagu Terbit')->assertSee('Lagu Antre')->assertSee('menunggu ditinjau');

        $limited = $this->user('MITRA', ['view-reporting', 'view-releases']);
        $this->actingAs($limited)->get('/admin?releases=processing')->assertOk()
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

    public function test_a_month_range_limits_the_figures_and_the_chart(): void
    {
        $user = $this->user('RENTANG');
        foreach (['2026-01-01' => 100, '2026-03-01' => 200, '2026-05-01' => 400] as $month => $streams) {
            DB::table('report_aggregate_monthly')->insert(['profileid' => $user->profile->id, 'reporting_month' => '2026-06-01', 'sales_month' => $month, 'quantity' => $streams, 'client_rupiah_exact' => 1]);
        }
        Release::create(['profileid' => $user->profile->id, 'title' => 'Lagu Lama', 'type' => 'single', 'status' => 'released'])->forceFill(['created_at' => '2025-05-10'])->save();

        $page = $this->actingAs($user)->get('/overview?from=2026-03&to=2026-01')->assertOk()
            ->assertSee('Rentang Bulan')->assertDontSee('Estimasi Royalti')->assertDontSee('Lagu Lama');
        $this->assertSame([100, 0, 200], $page->viewData('chart')['streams']->all());
        $this->assertSame(0, $page->viewData('distribution')->sum());

        // Rubbish in the address is ignored, not an error: the usual view, with "all time" on offer.
        $usual = $this->get('/overview?from=abc&to[]=1')->assertOk()->assertSee('6 bulan terakhir')->assertSee('?range=all', false);
        $this->assertSame(700, $usual->viewData('chart')['streams']->sum());

        // All time reaches back to the oldest record (May 2025), one column per month.
        DB::table('report_aggregate_monthly')->insert(['profileid' => $user->profile->id, 'reporting_month' => '2026-06-01', 'sales_month' => '2024-01-01', 'quantity' => 9, 'client_rupiah_exact' => 1]);
        $all = $this->get('/overview?range=all')->assertOk()->assertSee('Lagu Lama')->viewData('chart');
        $this->assertSame(9, $all['streams']->first());
        $this->assertSame(709, $all['streams']->sum());
        $this->assertGreaterThan(24, $all['labels']->count());
    }

    public function test_a_staff_member_with_music_has_two_separate_workspaces(): void
    {
        $admin = $this->user('BOS', ['view-reporting', 'view-releases', 'view-releases-all']);
        $this->catalogue($admin, 'Lagu Bos', 'released', 1234);
        $this->catalogue($this->user('LAIN'), 'Lagu Orang Lain', 'released', 7000);

        $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertSee('class="sf-mode"', false)->assertDontSee('Release Queue')->assertDontSee('Recent Activity')->assertSee('8.234')
            ->assertSee('class="sf-search"', false)->assertSee('Alat Administrasi')->assertDontSee('Transaksi Saya');
        $this->get('/overview')->assertOk()
            ->assertSee('class="sf-mode"', false)->assertSee('1.234')->assertSee('Transaksi Saya')
            ->assertDontSee('Lagu Orang Lain')->assertDontSee('8.234')->assertDontSee('Alat Administrasi')
            ->assertDontSee('Release Queue')->assertDontSee('class="sf-search"', false);
        // A shared page keeps the side the person came from.
        $this->get('/profile')->assertOk()->assertDontSee('Alat Administrasi');
        $this->get('/admin');
        $this->get('/profile')->assertOk()->assertSee('Alat Administrasi')->assertDontSee('Transaksi Saya');
    }

    public function test_staff_get_the_crm_switch_and_the_artist_side_only_with_their_own_music(): void
    {
        $this->actingAs($this->user('PETUGAS', ['view-releases']))->get('/admin')->assertOk()->assertSee('class="sf-mode"', false)
            ->assertSee(route('crm.home'))->assertDontSee('>Artist</a>', false);

        $artist = $this->user('ARTIS');
        $this->catalogue($artist, 'Lagu', 'released', 1);
        $this->actingAs($artist)->get('/overview')->assertOk()->assertDontSee('class="sf-mode"', false)->assertDontSee('Alat Administrasi');
        $this->get('/admin')->assertForbidden();
    }

    public function test_admin_overview_hides_money_without_reporting_access(): void
    {
        $this->catalogue($this->user('LAIN'), 'Lagu Terbit', 'released', 7000);

        $this->actingAs($this->user('MITRA', ['view-releases', 'view-releases-all']))->get('/admin')->assertOk()
            ->assertSee('Lagu Terbit')->assertDontSee('7.000')->assertDontSee('14.000')->assertDontSee('data-chart="revenue"', false);
    }

    public function test_a_staff_account_without_a_profile_can_open_the_admin_overview(): void
    {
        $admin = User::create(['name' => 'Tanpa Profil', 'email' => 'tanpa@example.test', 'password' => 'secret-pass']);
        $admin->forceFill(['email_verified_at' => now()])->save();
        $admin->roles()->attach(Role::create(['name' => 'Staf', 'description' => 'x']));

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee(route('crm.home'));
    }

    public function test_statuses_are_named_as_on_the_release_list_and_filter_one_by_one(): void
    {
        $user = $this->user('STATUS');
        $this->catalogue($user, 'Lagu Antre', 'pending', 1);
        Release::create(['profileid' => $user->profile->id, 'title' => 'Lagu Diperiksa', 'type' => 'single', 'status' => 'review']);

        $this->actingAs($user)->get('/overview')->assertOk()
            ->assertSee('Menunggu')->assertSee('Sedang Ditinjau')->assertDontSee('Diproses')->assertDontSee('Didistribusikan');
        $this->get('/overview')->assertSee('releases=uploading', false)->assertDontSee('releases=revision', false)->assertDontSee('releases=rejected', false);
        $this->get('/overview?releases=review')->assertSee('Lagu Diperiksa')->assertDontSee('Lagu Antre');
    }
}
