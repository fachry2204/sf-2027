<?php

namespace Tests\Feature;

use App\Models\Release;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ArtistAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.ui_locale' => 'id']);
    }

    private function user(string $name, bool $publishing = false): User
    {
        $user = User::create(['name' => $name, 'email' => uniqid().'@example.test', 'password' => 'secret-pass']);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->profile()->create(['firstname' => $name, 'phone' => '', 'is_company' => 0, 'status' => 'verified', 'feature_aggregator' => 1, 'feature_publishing' => $publishing,
            'address1' => 'x', 'zip' => '1', 'country' => 'ID', 'bankname' => 'x', 'bankbranch' => 'x', 'accountname' => 'x', 'accountnumber' => '1']);

        return $user->fresh();
    }

    private function seedArtist(User $u, string $title, int $streams, string $platform, string $country): Release
    {
        $p = $u->profile->id;
        DB::table('report_imports')->insertOrIgnore(['id' => 1, 'userid' => $u->id, 'source' => 'believe', 'original_filename' => 'x.csv', 'created_at' => now(), 'updated_at' => now()]);
        $rel = Release::create(['profileid' => $p, 'title' => $title, 'type' => 'single', 'status' => 'released']);
        $trackId = DB::table('tracks')->insertGetId(['profileid' => $p, 'title' => $title.' Track', 'isrc' => 'ID'.$p.'0001', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('release_track')->insert(['release_id' => $rel->id, 'track_id' => $trackId]);
        foreach (['2026-02-01', '2026-03-01'] as $m) {
            $row = ['profileid' => $p, 'reporting_month' => '2026-06-01', 'sales_month' => $m, 'quantity' => $streams, 'client_rupiah_exact' => $streams * 3, 'rupiah_exact' => $streams * 4];
            DB::table('report_aggregate_monthly')->insert($row);
            DB::table('report_aggregate_platforms')->insert($row + ['platform' => $platform]);
            DB::table('report_aggregate_countries')->insert($row + ['country' => $country]);
            DB::table('report_aggregate_tracks')->insert($row + ['trackid' => $trackId]);
            DB::table('report_rows')->insert(['report_import_id' => 1, 'reporting_month' => '2026-06-01', 'label_name' => 'x', 'artist_name' => 'x', 'release_title' => 'x', 'track_title' => 'x', 'upc' => 'x', 'isrc' => 'x', 'net_revenue' => 0, 'profileid' => $p, 'trackid' => $trackId, 'status' => 'finalized', 'platform' => $platform, 'region' => $country, 'quantity' => $streams, 'client_rupiah_exact' => $streams * 3, 'sales_month' => $m] + []);
        }

        return $rel;
    }

    public function test_artist_sees_only_own_numbers_and_artist_share(): void
    {
        $mine = $this->user('SAYA');
        $this->seedArtist($mine, 'Lagu Saya', 1000, 'Spotify', 'Indonesia');
        $this->seedArtist($this->user('LAIN'), 'Lagu Orang Lain', 9000, 'TikTok', 'Malaysia');

        $page = $this->actingAs($mine)->get('/analytics?range=all')->assertOk()
            ->assertSee('Lagu Saya')->assertSee('2.000')->assertSee('Rp 6.000')->assertSee('Spotify')->assertSee('Indonesia')
            ->assertDontSee('Lagu Orang Lain')->assertDontSee('Malaysia')->assertDontSee('Rp 8.000')
            ->assertDontSee('data-tab="publishing"', false);
        // the social plan names TikTok for everyone, so the other artist's platform is checked in the data
        $this->assertSame(['Spotify'], $page->viewData('d')['platforms']->pluck('name')->all());
    }

    public function test_release_detail_ignores_other_artists_release_id(): void
    {
        $mine = $this->user('SAYA');
        $this->seedArtist($mine, 'Lagu Saya', 1000, 'Spotify', 'Indonesia');
        $other = $this->seedArtist($this->user('LAIN'), 'Lagu Orang Lain', 9000, 'TikTok', 'Malaysia');

        $this->actingAs($mine)->get('/analytics?release='.$other->id)->assertOk()->assertDontSee('Lagu Orang Lain');
    }

    public function test_csv_and_publishing_tab(): void
    {
        $mine = $this->user('SAYA', true);
        $this->seedArtist($mine, 'Lagu Saya', 1000, 'Spotify', 'Indonesia');

        $this->actingAs($mine)->get('/analytics')->assertOk()->assertSee('data-tab="publishing"', false);
        $this->actingAs($mine)->get('/analytics?csv=1')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_page_works_without_any_data(): void
    {
        $this->actingAs($this->user('BARU'))->get('/analytics')->assertOk();
    }
}
