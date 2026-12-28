<?php

namespace Tests\Feature;

use App\Models\User\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Needs a migrated soundfresh_test_* database. */
class LandingPageTest extends TestCase
{
    use DatabaseTransactions;

    private function release(string $title, string $status): int
    {
        $id = DB::table('releases')->insertGetId(['title' => $title, 'status' => $status, 'type' => 'single',
            'primaryartists' => json_encode([['name' => 'Artis '.$title]]), 'releaseddate' => now()->toDateString(),
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('filestorage')->insert(['disk' => 'local', 'identifier' => "covers/$id.jpeg", 'original_name' => 'c.jpeg',
            'mime_type' => 'image/jpeg', 'size' => 3, 'type' => 'cover', 'owner_type' => \App\Models\Release::class,
            'owner_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Storage::disk('local')->put("covers/$id.jpeg", 'img');

        return $id;
    }

    public function test_only_published_releases_and_their_covers_are_public(): void
    {
        Storage::fake('local');
        $live = $this->release('Lagu Terbit', 'released');
        $draft = $this->release('Lagu Rahasia', 'draft');

        $this->get('/')
            ->assertSee('Lagu Terbit')
            ->assertSee('Artis Lagu Terbit')
            ->assertSee(route('landing.cover', $live))
            ->assertDontSee('Lagu Rahasia');

        $this->get(route('landing.cover', $live))->assertOk();
        $this->get(route('landing.cover', $draft))->assertNotFound();
    }

    public function test_admin_chooses_the_featured_release(): void
    {
        Storage::fake('local');
        $live = $this->release('Lagu Unggulan', 'released');
        $draft = $this->release('Lagu Draf', 'draft');

        $this->actingAs(User::factory()->create())->post(route('admin.landing.update'))->assertForbidden();

        Gate::before(fn () => true);
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('admin.landing.update'), ['featured' => "$draft | x"])
            ->assertSessionHasErrors('featured');
        $this->actingAs($admin)->post(route('admin.landing.update'), ['featured' => "$live | Lagu Unggulan", 'address' => 'Jalan Uji 1'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('admin.landing.index'))->assertOk()->assertSee('Lagu Unggulan');

        auth()->logout();
        $this->get('/')
            ->assertDontSee('Rilis unggulan')
            ->assertSee('Jalan Uji 1')
            ->assertDontSee('2.450.000');
    }

    public function test_all_releases_page_shows_only_arrived_dates_and_links_spotify(): void
    {
        Storage::fake('local');
        $live = $this->release('Lagu Lama', 'released');
        $planned = $this->release('Lagu Tanggal Rencana', 'released');
        $future = $this->release('Lagu Besok', 'released');
        DB::table('releases')->where('id', $planned)->update(['releaseddate' => null, 'releaseon' => now()->subDay()->toDateString()]);
        DB::table('releases')->where('id', $future)->update(['releaseddate' => now()->addDay()->toDateString(), 'upc' => '123']);
        DB::table('releases')->where('id', $live)->update(['upc' => '999000111']);

        $this->get(route('landing.releases', ['q' => 'Lagu']))
            ->assertOk()
            ->assertSee('Lagu Lama')
            ->assertSee('Lagu Tanggal Rencana')
            ->assertSee(route('landing.spotify', $live))
            ->assertDontSee('Lagu Besok')
            ->assertDontSee('999000111');
        $this->get(route('landing.releases', ['q' => 'Artis Lagu Lama']))->assertDontSee('Lagu Tanggal Rencana');
        $this->get(route('landing.cover', $future))->assertNotFound();
        $this->get(route('landing.spotify', $future))->assertNotFound();

        config(['services.spotify.client_id' => null]);
        $this->get(route('landing.spotify', $live))
            ->assertRedirect('https://open.spotify.com/search/'.rawurlencode('Lagu Lama Artis Lagu Lama'));

        config(['services.spotify.client_id' => 'id', 'services.spotify.client_secret' => 'secret']);
        Cache::flush();
        Http::fake([
            'accounts.spotify.com/*' => Http::response(['access_token' => 't']),
            'api.spotify.com/*' => Http::response(['albums' => ['items' => [['external_urls' => ['spotify' => 'https://open.spotify.com/album/abc']]]]]),
        ]);
        $this->get(route('landing.spotify', $live))->assertRedirect('https://open.spotify.com/album/abc');
    }

    public function test_alphabet_lists_titles_starting_with_the_letter_in_order(): void
    {
        Storage::fake('local');
        $this->release('Zzq Kedua', 'released');
        $this->release('Zzq Awal', 'released');
        $this->release('Qqz Lain', 'released');

        $this->get(route('landing.releases', ['huruf' => 'z', 'q' => 'Zzq']))
            ->assertOk()->assertSeeInOrder(['Zzq Awal', 'Zzq Kedua'])->assertDontSee('Qqz Lain');
        $this->get(route('landing.releases', ['huruf' => "' or 1", 'q' => 'Qqz']))->assertOk()->assertSee('Qqz Lain');
    }

    public function test_public_pages_carry_search_engine_tags(): void
    {
        DB::table('app_settings')->where('key', 'like', 'landing.%')->delete();
        config(['landing.address' => '</script><b>x']);

        $this->get('/')
            ->assertSee('Aggregator Musik Gratis Indonesia')
            ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
            ->assertSee('application/ld+json', false)
            ->assertDontSee('</script><b>x', false)
            ->assertDontSee('noindex');
        $this->get(route('landing.releases', ['q' => 'abc']))->assertSee('noindex, nofollow');
        $this->get(route('landing.releases', ['huruf' => 'A']))->assertDontSee('noindex');
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('landing.releases').'</loc>', false);
    }

    public function test_trust_cards_count_published_releases_only(): void
    {
        Storage::fake('local');
        $before = \App\Services\LandingSettings::stats();
        Cache::flush();
        $album = $this->release('Album Angka', 'released');
        $this->release('Draf Angka', 'draft');
        DB::table('releases')->where('id', $album)->update(['type' => 'album']);

        $after = \App\Services\LandingSettings::stats();
        $this->assertSame($before['albums'] + 1, $after['albums']);
        $this->assertSame($before['artists'] + 1, $after['artists']);
        $this->get('/')->assertSee('Sudah dipercaya musisi Indonesia');
    }

    public function test_main_heading_faq_and_robots_help_search_engines(): void
    {
        DB::table('app_settings')->where('key', 'like', 'landing.%')->delete();

        $html = $this->get('/')->assertSee('"@type":"FAQPage"', false)->getContent();
        preg_match('~<h1>(.*?)</h1>~s', $html, $h1);
        $this->assertStringContainsStringIgnoringCase('aggregator musik Indonesia', strip_tags($h1[1]));
        $this->assertSame(1, substr_count($html, '<h1'));

        $this->get('/robots.txt')->assertOk()
            ->assertSee('Disallow: /admin')
            ->assertSee('Sitemap: '.route('landing.sitemap'));
    }

    public function test_signed_in_user_can_open_privacy_and_terms(): void
    {
        $this->actingAs(new User)->get(route('register.tnc'))->assertOk()
            ->assertSee('PEMROSESAN DATA PRIBADI')->assertSee('PEMBAYARAN DAN ROYALTI')->assertSee('<header>', false)->assertSee('<footer>', false);
        $this->get(route('landing.privacy'))->assertOk()
            ->assertSee('PEMROSESAN DATA PRIBADI')->assertDontSee('PEMBAYARAN DAN ROYALTI')->assertSee('<header>', false)->assertSee('<footer>', false);
    }

    public function test_search_matches_artist_and_track_in_any_case(): void
    {
        Storage::fake('local');
        $id = $this->release('Judul Kwx', 'released');
        $track = DB::table('tracks')->insertGetId(['title' => 'Trek Vvz', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('release_track')->insert(['release_id' => $id, 'track_id' => $track, 'track_order' => 1, 'created_at' => now(), 'updated_at' => now()]);

        foreach (['ARTIS judul kwx', 'trek vvz', 'kwx artis'] as $words) {
            $this->get(route('landing.releases', ['q' => $words]))->assertSee('Judul Kwx');
        }
        $this->get(route('landing.releases', ['q' => 'kwx tidakada']))->assertDontSee('Judul Kwx');
    }

    public function test_known_platforms_get_a_logo(): void
    {
        foreach (['Spotify', 'Apple Music', 'YouTube Music', 'TikTok', 'Deezer'] as $name) {
            $this->assertNotNull(\App\Services\LandingSettings::logo($name), $name);
        }
        $this->assertNull(\App\Services\LandingSettings::logo('Platform Lain'));
        $this->assertNull(\App\Services\LandingSettings::logo('../../.env'));
    }

    public function test_panel_edits_the_page_and_empty_falls_back_to_default(): void
    {
        Gate::before(fn () => true);
        $admin = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.landing.update'), [
            'hero_title1' => 'Judul Baru', 'platforms' => "Satu\r\n<b>Dua</b>", 'show_cta' => '0', 'releases_count' => '6',
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.landing.update'), ['releases_count' => '99'])
            ->assertSessionHasErrors('releases_count');
        $this->actingAs($admin)->get(route('admin.landing.index'))->assertOk()->assertSee('Judul Baru');
        $this->actingAs($admin)->get(route('admin.landing.preview'))->assertOk()
            ->assertSee('Judul Baru')
            ->assertSee('&lt;b&gt;Dua&lt;/b&gt;', false)
            ->assertDontSee('Saatnya lagumu didengar');

        $this->actingAs($admin)->post(route('admin.landing.update'), ['hero_title1' => '']);
        $this->actingAs($admin)->get(route('admin.landing.preview'))->assertSee('Bawa lagumu');
    }

    public function test_guest_sees_the_landing_page_without_empty_contacts(): void
    {
        config(['landing' => ['email' => null, 'whatsapp' => null, 'address' => null]]);
        DB::table('app_settings')->where('key', 'like', 'landing.%')->delete();

        $this->get('/')
            ->assertOk()
            ->assertSee(route('register'))
            ->assertSee(route('login'))
            ->assertSee(route('landing.privacy'))
            ->assertDontSee('id="kontak"', false)
            ->assertDontSee('href="#kontak"', false);
    }

    public function test_configured_contacts_are_shown(): void
    {
        config(['landing' => ['email' => 'halo@example.test', 'whatsapp' => '0812-3456-7890', 'address' => 'Jalan Uji 1']]);

        $this->get('/')
            ->assertSee('mailto:halo@example.test', false)
            ->assertSee('https://wa.me/6281234567890', false)
            ->assertSee('Jalan Uji 1');
    }

    public function test_signed_in_user_sees_the_page_with_a_dashboard_button(): void
    {
        $this->actingAs(new User)->get('/')->assertOk()->assertSee('Dashboard')->assertDontSee('Daftar Gratis');
    }
}
