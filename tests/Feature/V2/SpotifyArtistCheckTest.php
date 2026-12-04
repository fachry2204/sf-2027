<?php

namespace Tests\Feature\V2;

use App\Models\User\User;
use App\V2\Domains\Common\Services\SpotifyArtistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SpotifyArtistCheckTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '4Z8W4fKeB5YxbusRsdQVPb';

    private function check(string $url)
    {
        return $this->actingAs(User::factory()->create(['email_verified_at' => now()]))
            ->getJson('/v2/session/common/spotify-artist?url=' . urlencode($url));
    }

    public function test_only_artist_links_yield_an_id(): void
    {
        $id = self::ID;
        foreach (["https://open.spotify.com/artist/$id", "https://open.spotify.com/intl-id/artist/$id?si=x", "https://artists.spotify.com/c/artist/$id/home"] as $url) {
            $this->assertSame($id, SpotifyArtistService::artistId($url), $url);
        }
        foreach (["https://open.spotify.com/track/$id", "https://open.spotify.com/artist/short", "https://evil.test/open.spotify.com/artist/$id", "https://open.spotify.com.evil.test/artist/$id", ''] as $url) {
            $this->assertNull(SpotifyArtistService::artistId($url), $url);
        }
    }

    public function test_a_client_sent_id_is_replaced_by_the_one_in_the_link(): void
    {
        $artists = SpotifyArtistService::withIds([['spotify' => 'https://open.spotify.com/artist/' . self::ID, 'spotify_id' => 'x'], ['spotify' => '', 'spotify_id' => 'x']]);

        $this->assertSame(self::ID, $artists[0]['spotify_id']);
        $this->assertArrayNotHasKey('spotify_id', $artists[1]);
    }

    public function test_without_keys_only_the_link_form_is_checked(): void
    {
        config(['services.spotify.client_id' => null]);
        Http::fake();

        $this->check('https://open.spotify.com/track/' . self::ID)->assertStatus(422);
        $this->check('https://open.spotify.com/artist/' . self::ID)->assertOk()->assertJsonPath('data.id', self::ID)->assertJsonPath('data.name', null);
        Http::assertNothingSent();
    }

    public function test_with_keys_the_artist_name_comes_from_spotify(): void
    {
        config(['services.spotify.client_id' => 'a', 'services.spotify.client_secret' => 'b']);
        Cache::forget('spotify.token');
        Http::fake([
            'accounts.spotify.com/*' => Http::response(['access_token' => 't']),
            'api.spotify.com/v1/artists/' . self::ID => Http::response(['name' => 'Radiohead']),
            'api.spotify.com/*' => Http::response([], 404),
        ]);

        $this->check('https://open.spotify.com/artist/' . self::ID)->assertOk()->assertJsonPath('data.name', 'Radiohead');
        $this->check('https://open.spotify.com/artist/0000000000000000000000')->assertStatus(422);
    }
}
