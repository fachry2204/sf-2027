<?php

namespace App\V2\Domains\Common\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SpotifyArtistService
{
    /** The artist id in a Spotify artist link (public or Spotify for Artists), or null. */
    public static function artistId(?string $url): ?string
    {
        $pattern = '~^https://(?:open\.spotify\.com/(?:intl-[a-z-]+/)?artist|artists\.spotify\.com/c/(?:[a-z-]+/)?artist)/([A-Za-z0-9]{22})(?:[/?#]|$)~i';

        return preg_match($pattern, trim((string) $url), $match) ? $match[1] : null;
    }

    /** Stored artists carry the id read from their own link; a client-sent id is never trusted. */
    public static function withIds(array $artists): array
    {
        return array_map(function ($artist) {
            if (! is_array($artist)) {
                return $artist;
            }
            unset($artist['spotify_id']);
            if ($id = self::artistId($artist['spotify'] ?? null)) {
                $artist['spotify_id'] = $id;
            }

            return $artist;
        }, $artists);
    }

    public function configured(): bool
    {
        return config('services.spotify.client_id') && config('services.spotify.client_secret');
    }

    /**
     * The artist's name on Spotify, or null when Spotify has no such artist.
     * Throws when Spotify cannot be asked (bad credentials, outage, quota).
     */
    public function name(string $id): ?string
    {
        $token = Cache::remember('spotify.token', 3000, fn () => Http::asForm()->timeout(10)
            ->withBasicAuth(config('services.spotify.client_id'), config('services.spotify.client_secret'))
            ->post('https://accounts.spotify.com/api/token', ['grant_type' => 'client_credentials'])
            ->throw()->json('access_token'));

        $response = Http::withToken($token)->timeout(10)->get("https://api.spotify.com/v1/artists/{$id}");

        if (in_array($response->status(), [400, 404], true)) {
            return null;
        }
        if ($response->status() === 401) {
            Cache::forget('spotify.token');
        }

        return $response->throw()->json('name');
    }
}
