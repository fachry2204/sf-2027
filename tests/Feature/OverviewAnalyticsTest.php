<?php

namespace Tests\Feature;

use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\User\User;
use App\Services\OverviewAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OverviewAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function seedProfile(string $name, int $streams, string $platform, string $country, array $months = ['2026-02-01', '2026-03-01']): int
    {
        $user = User::create(['name' => $name, 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $p = $user->profile()->create(['firstname' => $name, 'phone' => '', 'is_company' => 0, 'status' => 'verified', 'feature_aggregator' => 1,
            'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'x', 'bankbranch' => 'x', 'accountname' => 'x', 'accountnumber' => '1'])->id;
        $trackId = DB::table('tracks')->insertGetId(['profileid' => $p, 'title' => $name.' Track', 'isrc' => 'ID'.$p.'0001', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($months as $m) {
            $row = ['profileid' => $p, 'reporting_month' => '2026-06-01', 'sales_month' => $m, 'quantity' => $streams, 'client_rupiah_exact' => $streams * 3, 'rupiah_exact' => $streams * 4];
            DB::table('report_aggregate_monthly')->insert($row);
            DB::table('report_aggregate_platforms')->insert($row + ['platform' => $platform]);
            DB::table('report_aggregate_countries')->insert($row + ['country' => $country]);
            DB::table('report_aggregate_tracks')->insert($row + ['trackid' => $trackId]);
        }

        return $p;
    }

    public function test_artist_scope_isolated_and_uses_artist_share(): void
    {
        $a = $this->seedProfile('A', 1000, 'Spotify', 'Indonesia');
        $this->seedProfile('B', 9000, 'TikTok', 'Malaysia');
        $ov = app(OverviewAnalytics::class)->build($a, 'all');

        $this->assertSame(2000, $ov['streams']);
        $this->assertSame(6000.0, $ov['kpis'][1]['value']); // client share, not 8000
        $this->assertSame(['Spotify'], $ov['dist']->pluck('name')->all());
        $this->assertSame(['Indonesia'], $ov['countries']->pluck('name')->all());
        $this->assertSame(['A Track'], $ov['tracks']->pluck('name')->all());
    }

    public function test_admin_sees_whole_platform_and_total_revenue(): void
    {
        $this->seedProfile('A', 1000, 'Spotify', 'Indonesia');
        $this->seedProfile('B', 9000, 'TikTok', 'Malaysia');
        $ov = app(OverviewAnalytics::class)->build(null, 'all');

        $this->assertSame(20000, $ov['streams']);
        $this->assertSame(80000.0, $ov['kpis'][1]['value']);
    }

    public function test_platform_filter_and_missing_listeners(): void
    {
        $this->seedProfile('A', 1000, 'Spotify', 'Indonesia');
        $this->seedProfile('B', 9000, 'TikTok', 'Malaysia');
        $ov = app(OverviewAnalytics::class)->build(null, 'all', 'TikTok');

        $this->assertSame(18000, $ov['streams']);
        $listeners = collect($ov['kpis'])->firstWhere('key', 'listeners');
        $this->assertNull($listeners['value']); // not provided by the source: no fake number
    }

    public function test_growth_against_previous_window_and_freshness(): void
    {
        $p = $this->seedProfile('A', 100, 'Spotify', 'Indonesia', ['2025-10-01', '2026-03-01']);
        DB::table('report_aggregate_monthly')->where('profileid', $p)->where('sales_month', '2026-03-01')->update(['quantity' => 300]);
        DB::table('report_aggregate_monthly')->insert(['profileid' => $p, 'reporting_month' => '2026-06-01', 'sales_month' => '2025-06-01', 'quantity' => 100, 'client_rupiah_exact' => 300, 'rupiah_exact' => 400]);
        $ov = app(OverviewAnalytics::class)->build($p, '6');

        $this->assertSame(300.0, (float) $ov['kpis'][0]['change']); // 400 vs 100 streams
        $this->assertTrue($ov['freshness']['delayed']);
        $this->assertSame('2026-03', $ov['freshness']['through']);
    }

    public function test_admin_page_renders_overview_with_platform_filter(): void
    {
        $this->seedProfile('A', 1000, 'Spotify', 'Indonesia');
        $this->seedProfile('B', 9000, 'TikTok', 'Malaysia');
        $admin = User::create(['name' => 'Admin', 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $admin->forceFill(['email_verified_at' => now()])->save();
        $role = Role::create(['name' => 'Analis', 'description' => 'Test']);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => 'view-reporting'], ['name' => 'view-reporting', 'description' => '', 'category' => 'test'])->id);
        $admin->roles()->attach($role);

        $this->actingAs($admin)->get('/admin/analytics?range=all&platform=TikTok')->assertOk()
            ->assertSee('Estimated Royalty')->assertSee('Data not provided by source')->assertSee('18.000')->assertSee('B Track');
    }

    public function test_royalty_paid_and_outstanding_are_scoped_and_all_time(): void
    {
        $a = $this->seedProfile('A', 1000, 'Spotify', 'Indonesia');
        $b = $this->seedProfile('B', 9000, 'TikTok', 'Malaysia');
        $set = fn (int $p, string $status, int $total) => DB::table('settlements')->insert(['profileid' => $p, 'type' => 'aggregator', 'recipient_type' => 'x', 'recipient_id' => $p,
            'gross' => $total, 'aggregator' => 0, 'subtotal' => $total, 'tax' => 0, 'tax2' => 0, 'total' => $total, 'taxrate' => 0, 'taxrate2' => 0, 'status' => $status, 'skip_carryover_check' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $set($a, 'transferred', 500); $set($a, 'pending', 200); $set($a, 'carried_over', 50); $set($a, 'cancelled', 999); $set($b, 'transferred', 7000);
        // already absorbed into a later settlement: must not be counted twice
        $set($a, 'carried_over', 4000);
        DB::table('settlements')->where('total', 4000)->update(['skip_carryover_check' => 1]);

        $mine = app(OverviewAnalytics::class)->build($a, '6')['royalty'];
        $this->assertSame(500.0, $mine['paid']);
        $this->assertSame(250.0, $mine['outstanding']);
        $this->assertSame(7500.0, app(OverviewAnalytics::class)->build(null, '6')['royalty']['paid']);
    }

    public function test_platform_table_has_share_and_growth(): void
    {
        $p = $this->seedProfile('A', 100, 'Spotify', 'Indonesia', ['2025-10-01', '2026-03-01']);
        DB::table('report_aggregate_platforms')->where('profileid', $p)->where('sales_month', '2026-03-01')->update(['quantity' => 300]);
        DB::table('report_aggregate_monthly')->where('profileid', $p)->where('sales_month', '2026-03-01')->update(['quantity' => 300]);
        DB::table('report_aggregate_platforms')->insert(['profileid' => $p, 'reporting_month' => '2026-06-01', 'sales_month' => '2025-06-01', 'quantity' => 100, 'client_rupiah_exact' => 300, 'rupiah_exact' => 400, 'platform' => 'Spotify']);
        $row = app(OverviewAnalytics::class)->build($p, '6')['platforms'][0];

        $this->assertSame('Spotify', $row['name']);
        $this->assertSame(300.0, (float) $row['growth']); // 400 vs 100
        $this->assertSame(100.0, (float) $row['share']);
    }

    public function test_export_is_scoped_and_neutralises_formulas(): void
    {
        $a = $this->seedProfile('A', 1000, 'Spotify', 'Indonesia');
        $this->seedProfile('B', 9000, 'TikTok', 'Malaysia');
        DB::table('tracks')->where('profileid', $a)->update(['title' => '=HYPERLINK("http://x")']);
        $user = User::whereHas('profile', fn ($q) => $q->where('id', $a))->first();
        $user->forceFill(['email_verified_at' => now()])->save();

        $csv = $this->actingAs($user)->get('/analytics?range=all&export=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Spotify', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('TikTok', $csv);
        $this->assertStringNotContainsString('Malaysia', $csv);

        $xlsx = $this->actingAs($user)->get('/analytics?range=all&export=xlsx')->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->streamedContent()); // a zip container, i.e. a real xlsx

        $pdf = $this->actingAs($user)->get('/analytics?range=all&export=pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->streamedContent());

        $this->assertSame(3, DB::table('analytics_exports')->where('user_id', $user->id)->where('scope', 'artist')->count());
        $this->actingAs($user)->get('/analytics')->assertOk()->assertSee('analytics-2026-03.xlsx');
    }

    public function test_dsp_distribution_adds_up_to_total_streams(): void
    {
        $p = $this->seedProfile('A', 1000, 'P0', 'Indonesia');
        foreach (range(1, 6) as $i) {
            DB::table('report_aggregate_platforms')->insert(['profileid' => $p, 'reporting_month' => '2026-06-01', 'sales_month' => '2026-03-01', 'quantity' => 10 * $i, 'client_rupiah_exact' => 1, 'rupiah_exact' => 1, 'platform' => 'P'.$i]);
        }
        $ov = app(OverviewAnalytics::class)->build($p, 'all');

        $this->assertCount(6, $ov['dist']);
        $this->assertSame(__('Others'), $ov['dist']->last()['name']);
        $this->assertSame((int) $ov['dist']->sum('streams'), (int) DB::table('report_aggregate_platforms')->where('profileid', $p)->sum('quantity'));
        $this->assertEqualsWithDelta(100.0, $ov['dist']->sum('share'), 0.2);
    }

    private function row(int $p, array $o): void
    {
        DB::table('report_rows')->insert($o + ['profileid' => $p, 'report_import_id' => DB::table('report_imports')->first()?->id ?? DB::table('report_imports')->insertGetId(['userid' => 1, 'source' => 'believe', 'original_filename' => 'x.csv', 'created_at' => now(), 'updated_at' => now()]), 'reporting_month' => '2026-06-01', 'region' => 'x', 'release_title' => 'x', 'track_title' => 'x', 'upc' => 'x', 'isrc' => 'x', 'net_revenue' => 1, 'status' => 'finalized', 'platform' => 'Spotify', 'country' => 'ID', 'label_name' => 'L1', 'artist_name' => 'Art1',
            'quantity' => 100, 'rupiah_exact' => 400, 'client_rupiah_exact' => 300, 'sales_month' => '2026-03-01', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_country_label_artist_filters_use_report_rows_and_artist_role_ignores_label_artist(): void
    {
        $a = $this->seedProfile('A', 1000, 'Spotify', 'Indonesia');
        $this->row($a, ['country' => 'ID', 'label_name' => 'L1', 'artist_name' => 'Art1', 'quantity' => 100]);
        $this->row($a, ['country' => 'MY', 'label_name' => 'L2', 'artist_name' => 'Art2', 'quantity' => 40]);
        $svc = app(OverviewAnalytics::class);

        $this->assertSame(40, $svc->build(null, 'all', ['country' => 'MY'])['streams']);
        $this->assertSame(100, $svc->build(null, 'all', ['label' => 'L1'])['streams']);
        $this->assertSame('Art2', $svc->build(null, 'all', ['artist' => 'Art2'])['topArtist']['name']);
        $this->assertSame($svc->build($a, 'all')['streams'], $svc->build($a, 'all', ['artist' => 'Art2', 'label' => 'L2'])['streams']); // artist role: not filterable by artist/label
    }

    public function test_kpi_order_matches_dashboard(): void
    {
        $this->seedProfile('A', 1000, 'Spotify', 'Indonesia');
        $this->assertSame(['streams', 'revenue', 'listeners', 'artists', 'releases'], collect(app(OverviewAnalytics::class)->build(null, 'all')['kpis'])->pluck('key')->all());
    }

    public function test_no_data_gives_empty_state(): void
    {
        $ov = app(OverviewAnalytics::class)->build(null, '6');
        $this->assertFalse($ov['hasData']);
        $this->assertSame(0, $ov['streams']);
    }
}
