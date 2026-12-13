<?php

namespace App\Http\Controllers;

use App\Models\Release;
use App\Services\LandingSettings;
use App\V2\Domains\Common\Services\SpotifyArtistService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class LandingController extends Controller
{
    public function index(LandingSettings $settings)
    {
        return $this->preview($settings); // signed-in users see it too; the header offers their dashboard
    }

    /** The same page under the admin panel's preview address. */
    public function preview(LandingSettings $settings)
    {
        $stored = $settings->stored();
        $c = $settings->content($stored);

        $releases = $c['show_releases']
            ? LandingSettings::newestFirst(LandingSettings::publicReleases())->with(['cover', 'tracks'])
                ->limit((int) $c['releases_count'])->get()
            : collect();

        return view('landing', ['c' => $c, 'stats' => $c['show_stats'] ? LandingSettings::stats() : null, 'releases' => $releases, 'featured' => $settings->featured($stored)]);
    }

    public function privacy(LandingSettings $settings)
    {
        return view('legal', $settings->legalPage('privacy'));
    }

    public function sitemap()
    {
        $urls = [url('/'), route('landing.releases'), route('register.tnc'), route('landing.privacy')];
        $posts = \App\Models\Article::latestPublished(500);
        if ($posts->isNotEmpty()) {
            $urls = [...$urls, route('articles.index')];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn ($u) => '<url><loc>'.e($u).'</loc></url>', $urls))
            .$posts->map(fn ($a) => '<url><loc>'.e(route('articles.show', $a->slug)).'</loc><lastmod>'.$a->updated_at->toAtomString().'</lastmod></url>')->implode('')
            .'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots()
    {
        return response(implode("\n", ['User-agent: *', 'Disallow: /admin', 'Disallow: /rilis-spotify/', '', 'Sitemap: '.route('landing.sitemap'), '']),
            200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Every release the public may see, searchable by title or artist. */
    public function releases(Request $request, LandingSettings $settings)
    {
        $search = mb_substr(trim((string) $request->query('q')), 0, 80);
        $query = LandingSettings::publicReleases()->with(['cover', 'tracks']);
        if ($search !== '') {
            // Every word must match somewhere: release title, artist or track title, in any letter case.
            foreach (array_slice(preg_split('/\s+/u', mb_strtolower($search)), 0, 6) as $word) {
                $like = '%'.addcslashes($word, '%_\\').'%';
                $query->where(fn ($q) => $q->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(primaryartists) LIKE ?', [$like])
                    ->orWhereHas('tracks', fn ($t) => $t->whereRaw('LOWER(tracks.title) LIKE ?', [$like])));
            }
        }

        // A letter shows the titles starting with it, A to Z. No letter: newest first.
        $letter = strtoupper((string) $request->query('huruf'));
        $letter = preg_match('/^[A-Z]$/', $letter) ? $letter : '';
        if ($letter === '') {
            LandingSettings::newestFirst($query);
        } else {
            $query->whereRaw('TRIM(title) LIKE ?', [$letter.'%']);
            $query->orderByRaw('TRIM(title)')->orderBy('id');
        }

        return view('releases-public', [
            'releases' => $query->paginate(24)->withQueryString(),
            'letter' => $letter,
            'total' => LandingSettings::publicReleases()->count(),
            'stats' => LandingSettings::stats(),
            'search' => $search,
            'c' => $settings->content($settings->stored()),
        ]);
    }

    /** The exact Spotify album when the API keys are set, else a Spotify search for it. */
    public function spotify(int $release, SpotifyArtistService $spotify)
    {
        $release = LandingSettings::publicReleases()->findOrFail($release);
        $url = null;
        if ($release->upc && $spotify->configured()) {
            try {
                $url = $spotify->albumUrl((string) $release->upc);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return redirect()->away($url
            ?: 'https://open.spotify.com/search/'.rawurlencode(trim($release->title.' '.LandingSettings::artists($release))));
    }

    /** Public on purpose, but only the cover art of a release the public may see. */
    public function cover(Release $release)
    {
        $file = LandingSettings::publicReleases()->whereKey($release->id)->exists() ? $release->cover : null;

        abort_unless(
            $file && $file->disk === 'local'
                && in_array($file->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
                && Storage::disk('local')->exists($file->identifier),
            404
        );

        // shortcut: serves the original artwork (~700 KB); add resized copies if the page feels slow.
        return Storage::disk('local')->response($file->identifier, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
