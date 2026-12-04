<?php

namespace App\V2\Domains\Common\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;

use App\V2\Domains\Common\Services\CommonService;
use App\V2\Domains\Common\Services\SpotifyArtistService;

class CommonController extends Controller
{
    public function check_spotify_artist(SpotifyArtistService $spotify, Request $request)
    {
        $id = SpotifyArtistService::artistId($request->input('url'));
        if (! $id) {
            return response()->json(['message' => __('This is not a Spotify artist link.')], 422);
        }

        $name = null;
        if ($spotify->configured()) {
            try {
                $name = $spotify->name($id);
            } catch (\Throwable $e) {
                // The status only: the exception text may carry request headers.
                Log::warning('Spotify artist check failed', ['type' => get_class($e), 'code' => $e->getCode()]);

                return response()->json(['message' => __('Spotify could not be reached. Try again later.')], 422);
            }
            if ($name === null) {
                return response()->json(['message' => __('Spotify has no artist with this link.')], 422);
            }
        }

        return response()->json([
            'success' => true,
            'data' => ['id' => $id, 'name' => $name, 'url' => "https://open.spotify.com/artist/{$id}"],
        ]);
    }

    public function get_genre(CommonService $service, Request $request)
    {
        $current = $request->input('current');
        $genres = $service->get_genre($current);

        return response()->json([
            'success' => true,
            'data' => $genres
        ]);
    }

    public function get_subgenre(CommonService $service, string $genre, Request $request)
    {
        $current = $request->input('current');
        $subgenres = $service->get_subgenre($genre, $current);

        return response()->json([
            'success' => true,
            'data' => $subgenres
        ]);
    }

    public function get_versions(CommonService $service, Request $request)
    {
        $current = $request->input('current');
        $versions = $service->get_versions($current);

        return response()->json([
            'success' => true,
            'data' => $versions
        ]);
    }

    public function get_contributor_roles(CommonService $service, Request $request)
    {
        $current = $request->input('current');
        $contributor_roles = $service->get_contributor_roles($current);

        return response()->json([
            'success' => true,
            'data' => $contributor_roles
        ]);
    }

    public function get_production_roles(CommonService $service, Request $request)
    {
        $current = $request->input('current');
        $production_roles = $service->get_production_roles($current);

        return response()->json([
            'success' => true,
            'data' => $production_roles
        ]);
    }

    public function get_songwriter_roles(CommonService $service)
    {
        $songwriter_roles = $service->get_songwriter_roles();

        return response()->json([
            'success' => true,
            'data' => $songwriter_roles
        ]);
    }

    public function get_languages(CommonService $service)
    {
        $languages = $service->get_languages();

        return response()->json([
            'success' => true,
            'data' => $languages
        ]);
    }

    /**
     * Logs an API failure the customer's browser saw, so "Network error" reports
     * can be matched to a cause. Fields are capped: this is user-controlled input.
     */
    public function report_client_error(Request $request)
    {
        $data = $request->validate([
            'status' => ['required', 'integer', 'between:0,999'],
            'path' => ['required', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:1000'],
            'page' => ['nullable', 'string', 'max:255'],
            'online' => ['nullable', 'boolean'],
        ]);

        Log::warning('[client-api-error]', $data + [
            'user_id' => $request->user()?->id,
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'ip' => $request->ip(),
        ]);

        return response()->json(['success' => true]);
    }
}
