<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The Overview panels shared by the admin and the artist Analytics pages.
 * $profileId null = whole platform (total revenue); a profile id = that artist only (artist share).
 * Read-only. Months are the finest grain the reports have, so there is no daily trend.
 *
 * Filters: platform alone reads the per-platform aggregate. Country, release type, artist or label are only in the
 * finalized report rows, so any of them switches the numbers to that (slower, exact) source.
 */
class OverviewAnalytics
{
    public const RANGES = ['6', '12', 'ytd', 'all'];
    public const FILTERS = ['platform', 'country', 'type', 'artist', 'label'];

    /** Reports arrive about a quarter late; older than this many months counts as delayed. */
    private const DELAY_MONTHS = 4;

    /** A preset, or a month range written as "2025-01:2025-06". Anything else is the default. */
    public static function range(string $range): string
    {
        return in_array($range, self::RANGES, true) || preg_match('~^(19|20)\d\d-(0[1-9]|1[0-2]):(19|20)\d\d-(0[1-9]|1[0-2])$~', $range) ? $range : '6';
    }

    /**
     * First and last month of a range; the first is null for all time. Reports are monthly, so months are the finest step.
     *
     * @return array{0: ?Carbon, 1: Carbon}
     */
    public static function window(string $range, Carbon $latest): array
    {
        if (str_contains($range, ':')) {
            $months = explode(':', $range);
            sort($months); // picked the wrong way round

            return [Carbon::createFromFormat('!Y-m', $months[0]), Carbon::createFromFormat('!Y-m', $months[1])];
        }

        return [match ($range) {
            '12' => $latest->copy()->subMonths(11),
            'ytd' => $latest->copy()->startOfYear(),
            'all' => null,
            default => $latest->copy()->subMonths(5),
        }, $latest->copy()];
    }

    public function build(?int $profileId, string $range, string|array|null $filters = null): array
    {
        $range = self::range($range);
        $f = is_array($filters) ? $filters : ['platform' => $filters];
        $f = collect(self::FILTERS)->mapWithKeys(fn ($k) => [$k => (isset($f[$k]) && $f[$k] !== '') ? (string) $f[$k] : null])->all();
        if ($profileId) { // an artist never filters by other artists or labels
            $f['artist'] = $f['label'] = null;
        }
        $platform = $f['platform'];
        $needRows = (bool) ($f['country'] || $f['type'] || $f['artist'] || $f['label']);
        $useRows = $needRows || $platform;

        $owned = fn ($q, string $col = 'profileid') => $q->when($profileId, fn ($q) => $q->where($col, $profileId));
        $table = fn (string $name) => $owned(DB::table($name));
        // Admin sees the full revenue, an artist only their own share.
        $rev = $profileId ? 'client_rupiah_exact' : 'rupiah_exact';
        $c = fn (string $col, bool $rows) => $rows ? "r.$col" : $col;
        $money = fn (bool $rows) => 'COALESCE(SUM('.$c('quantity', $rows).'),0) streams, COALESCE(SUM('.$c($rev, $rows).'),0) revenue';

        $last = $table('report_aggregate_monthly')->max('sales_month');
        $to = $last ? Carbon::parse($last)->startOfMonth() : now()->startOfMonth();
        $latest = $to;
        [$from, $to] = self::window($range, $latest);
        $months = $from ? (int) $from->diffInMonths($to) + 1 : null;
        $window = $from ? [$from, $to] : null;
        $prev = $from ? [$from->copy()->subMonths($months), $from->copy()->subMonth()] : null;
        $within = fn ($q, ?array $w, string $col = 'sales_month') => $q->when($w, fn ($q) => $q->whereBetween($col, [$w[0]->toDateString(), $w[1]->copy()->endOfMonth()->toDateString()]));

        // Finalized report rows with every filter applied; $withPlatform false keeps the platform split visible.
        $rows = function (?array $w, bool $withPlatform = true) use ($owned, $within, $f) {
            $q = $owned(DB::table('report_rows as r')->where('r.status', 'finalized'), 'r.profileid')
                ->when($withPlatform && $f['platform'], fn ($q, $v) => $q->where('r.platform', $v))
                ->when($f['country'], fn ($q, $v) => $q->where('r.country', $v))
                ->when($f['artist'], fn ($q, $v) => $q->where('r.artist_name', $v))
                ->when($f['label'], fn ($q, $v) => $q->where('r.label_name', $v))
                ->when($f['type'], fn ($q, $v) => $q->join('release_track as rt', 'rt.track_id', '=', 'r.trackid')->join('releases as rl', 'rl.id', '=', 'rt.release_id')->where('rl.type', $v));

            return $within($q, $w, 'r.sales_month');
        };

        // Series source: totals, per-platform (platform filter only) or exact rows (any other filter).
        $series = fn (?array $w) => $needRows ? $rows($w) : $within($platform
            ? $table('report_aggregate_platforms')->where('platform', $platform)
            : $table('report_aggregate_monthly'), $w);
        $sum = fn (?array $w) => $series($w)->selectRaw($money($needRows))->first();
        $now = $sum($window);
        $before = $prev ? $sum($prev) : null;
        $delta = fn ($a, $b) => (float) $b > 0 ? round(($a - $b) / $b * 100, 1) : null;
        $per1000 = fn ($r) => $r->streams > 0 ? round($r->revenue / $r->streams * 1000) : 0;
        $ym = $needRows ? "DATE_FORMAT(r.sales_month,'%Y-%m')" : "DATE_FORMAT(sales_month,'%Y-%m')";

        $monthly = fn (?array $w) => $series($w)->selectRaw("$ym ym, ".$money($needRows))->groupBy('ym')->orderBy('ym')->get();
        $cur = $monthly($window)->when(!$from, fn ($x) => $x->slice(-24))->values();
        $old = $prev ? $monthly($prev)->values() : collect();
        $trend = $cur->map(fn ($r, $i) => [
            'label' => Carbon::createFromFormat('!Y-m', $r->ym)->locale(app()->getLocale())->isoFormat('MMM YY'),
            'streams' => (int) $r->streams, 'revenue' => (float) $r->revenue,
            'prevStreams' => isset($old[$i]) ? (int) $old[$i]->streams : null, 'prevRevenue' => isset($old[$i]) ? (float) $old[$i]->revenue : null,
        ])->values();

        // Platforms (the platform filter itself does not collapse the split, so you can see where it stands).
        $byPlatform = fn (?array $w) => ($needRows
            ? $rows($w, false)->selectRaw('r.platform name, '.$money(true))->groupBy('r.platform')
            : $within($table('report_aggregate_platforms'), $w)->selectRaw('platform name, '.$money(false))->groupBy('platform'))->orderByDesc('streams');
        $allPlatforms = $byPlatform($window)->get();
        $distTotal = max(1, (int) $allPlatforms->sum('streams'));
        $dist = $allPlatforms->take(5)->values();
        if ($allPlatforms->count() > 5) { // the rest becomes one slice, so the donut adds up to the same total as the KPI
            $dist->push((object) ['name' => __('Others'), 'streams' => $allPlatforms->slice(5)->sum('streams'), 'revenue' => 0]);
        }
        $platformPrev = $prev ? $byPlatform($prev)->get()->keyBy('name') : collect();
        $platformTotal = max(1, (int) $allPlatforms->sum('streams'));
        // Creations (videos made with a track, mostly TikTok and Meta) are one sales type inside the stream quantity.
        $creations = ($needRows
            ? $rows($window, false)->where('r.sales_type', 'Creation')->selectRaw('r.platform name, SUM(r.quantity) total')->groupBy('r.platform')
            : $within($table('report_aggregate_multi'), $window)->where('sales_type', 'Creation')->selectRaw('platform name, SUM(quantity) total')->groupBy('platform'))->pluck('total', 'name');
        $platforms = $allPlatforms->take(8)->map(function ($r) use ($platformPrev, $platformTotal, $creations) {
            $p = (int) ($platformPrev[$r->name]->streams ?? 0);

            return ['name' => $r->name, 'streams' => (int) $r->streams, 'creations' => (int) ($creations[$r->name] ?? 0), 'revenue' => (float) $r->revenue,
                'per1000' => $r->streams > 0 ? round($r->revenue / $r->streams * 1000) : 0,
                'share' => round($r->streams / $platformTotal * 100, 1), 'growth' => $p > 0 ? round(($r->streams - $p) / $p * 100, 1) : null];
        })->values();

        // Payouts are per quarterly settlement, not per month, so paid / outstanding are all-time (after tax), not tied to the period.
        // A carried-over row marked skip_carryover_check is already inside a later settlement, so it is not counted again.
        $settled = fn (array $statuses) => (float) $owned(DB::table('settlements'))->whereIn('status', $statuses)
            ->where(fn ($q) => $q->where('status', '!=', 'carried_over')->orWhere('skip_carryover_check', false))->sum('total');
        $royalty = ['reported' => (float) $now->revenue, 'paid' => $settled(['transferred']), 'outstanding' => $settled(['pending', 'carried_over'])];

        [$topNow, $topPrev] = [$this->topTracks($profileId, $window, $useRows ? $rows : null, $rev), $prev ? $this->topTracks($profileId, $prev, $useRows ? $rows : null, $rev, false) : collect()];
        $tracks = $topNow->map(function ($t) use ($topPrev) {
            $p = (int) ($topPrev[$t->id]->streams ?? 0);
            $t->growth = $p > 0 ? round(($t->streams - $p) / $p * 100, 1) : null;
            $t->artist = collect(json_decode((string) $t->primaryartists, true) ?: [])->pluck('name')->filter()->implode(', ');

            return $t;
        })->values();

        $countries = $useRows
            ? $rows($window)->whereNotNull('r.country')->selectRaw('r.country name, '.$money(true))->groupBy('r.country')->orderByDesc('streams')->limit(300)->get()
            : $within($table('report_aggregate_countries'), $window)->selectRaw('country name, '.$money(false))->groupBy('country')->orderByDesc('streams')->limit(300)->get();
        $countryTotal = max(1, (int) $countries->sum('streams'));

        $types = $useRows
            ? $rows($window)->join('release_track as rt2', 'rt2.track_id', '=', 'r.trackid')->join('releases', 'releases.id', '=', 'rt2.release_id')
                ->selectRaw('releases.type name, COALESCE(SUM(r.quantity),0) streams')->groupBy('releases.type')->orderByDesc('streams')->get()
            : $within(DB::table('report_aggregate_tracks as r')->when($profileId, fn ($q) => $q->where('r.profileid', $profileId)), $window, 'r.sales_month')
                ->join('release_track as rt', 'rt.track_id', '=', 'r.trackid')->join('releases', 'releases.id', '=', 'rt.release_id')
                ->selectRaw('releases.type name, COALESCE(SUM(r.quantity),0) streams')->groupBy('releases.type')->orderByDesc('streams')->get();
        $typeTotal = max(1, (int) $types->sum('streams'));

        $artistCount = $needRows
            ? (int) $rows($window)->distinct()->count('r.artist_name')
            : (int) $within(DB::table('report_aggregate_artists'), $window)->distinct()->count('artist_name');
        $topArtist = function (?array $w) use ($needRows, $rows, $within, $table, $rev) {
            $q = $needRows
                ? $rows($w)->selectRaw('r.artist_name name, COALESCE(SUM(r.quantity),0) streams')->groupBy('r.artist_name')
                : $within($table('report_aggregate_artists'), $w)->selectRaw('artist_name name, COALESCE(SUM(quantity),0) streams')->groupBy('artist_name');

            return $q->whereNotNull($needRows ? 'r.artist_name' : 'artist_name')->orderByDesc('streams')->first();
        };
        $ta = $topArtist($window);
        $taPrev = $ta && $prev ? ($needRows ? $rows($prev)->where('r.artist_name', $ta->name)->sum('r.quantity') : $within($table('report_aggregate_artists'), $prev)->where('artist_name', $ta->name)->sum('quantity')) : 0;
        $releaseCount = fn () => $profileId
            ? (int) DB::table('releases')->where('profileid', $profileId)->where('status', 'released')->count()
            : (int) DB::table('releases')->whereNotIn('status', ['draft', 'rejected'])->count();

        $kpis = [
            ['key' => 'streams', 'label' => __('Total Streams'), 'value' => (int) $now->streams, 'format' => 'n', 'change' => $delta($now->streams, $before?->streams),
                'hint' => __('Plays counted in the royalty reports.')],
            ['key' => 'revenue', 'label' => $profileId ? __('Your earnings') : __('Estimated Royalty'), 'value' => (float) $now->revenue, 'format' => 'rp', 'change' => $delta($now->revenue, $before?->revenue),
                'hint' => $profileId ? __('Your share, after the split.') : __('Royalty from the reports, before the split between artists and SoundFresh.')],
            // Listener counts are not in the royalty reports, so the card says so instead of showing a number.
            ['key' => 'listeners', 'label' => __('Monthly Listeners'), 'value' => null, 'format' => 'n', 'change' => null, 'hint' => __('Data not provided by source')],
        ];
        $kpis[] = $profileId
            ? ['key' => 'per1000', 'label' => __('Per 1,000 streams'), 'value' => $per1000($now), 'format' => 'rp', 'change' => $delta($per1000($now), $before ? $per1000($before) : null), 'hint' => __('Average earning per 1,000 plays.')]
            : ['key' => 'artists', 'label' => __('Total Artists'), 'value' => $artistCount, 'format' => 'n', 'change' => null, 'hint' => __('Artists with streams in the selected period.')];
        $kpis[] = ['key' => 'releases', 'label' => $profileId ? __('Live releases') : __('Total Releases'), 'value' => $releaseCount(), 'format' => 'n', 'change' => null,
            'hint' => $profileId ? __('Releases that are live on platforms.') : __('All releases except drafts and rejected ones.')];

        $lastImport = $profileId ? null : DB::table('report_imports')->where('status', 'completed')->latest('created_at')->first(['created_at', 'source']);

        return [
            'range' => ['key' => $range, 'from' => $from?->format('Y-m'), 'to' => $to->format('Y-m'), 'prevFrom' => $prev ? $prev[0]->format('Y-m') : null, 'prevTo' => $prev ? $prev[1]->format('Y-m') : null],
            'platform' => $platform,
            'filters' => $f,
            'options' => $this->options($profileId),
            'platformOptions' => $table('report_aggregate_platforms')->distinct()->orderBy('platform')->pluck('platform'),
            'hasData' => $last !== null,
            'kpis' => $kpis,
            'trend' => $trend,
            'prevStreams' => $before ? (int) $before->streams : null,
            'streams' => (int) $now->streams,
            'dist' => $dist->map(fn ($r) => ['name' => $r->name, 'streams' => (int) $r->streams, 'share' => round($r->streams / $distTotal * 100, 1)])->values(),
            'tracks' => $tracks,
            'topArtist' => $ta ? ['name' => $ta->name, 'streams' => (int) $ta->streams, 'growth' => (float) $taPrev > 0 ? round(($ta->streams - $taPrev) / $taPrev * 100, 1) : null] : null,
            'platforms' => $platforms,
            'royalty' => $royalty,
            'countries' => $countries->map(fn ($r) => ['name' => $r->name, 'streams' => (int) $r->streams, 'share' => round($r->streams / $countryTotal * 100, 1)])->values(),
            'types' => $types->map(fn ($r) => ['name' => $r->name ?: '-', 'streams' => (int) $r->streams, 'share' => round($r->streams / $typeTotal * 100)])->values(),
            'freshness' => [
                'through' => $last ? $latest->format('Y-m') : null,
                'delayed' => !$last || $latest->lt(now()->startOfMonth()->subMonths(self::DELAY_MONTHS)),
                'lastImport' => $lastImport?->created_at, 'source' => $lastImport?->source,
            ],
        ];
    }

    /** Values for the filter dropdowns, limited to what the viewer owns. Labels are cached: they come from the large rows table. */
    private function options(?int $profileId): array
    {
        $own = fn ($q) => $q->when($profileId, fn ($q) => $q->where('profileid', $profileId));

        return [
            'country' => $own(DB::table('report_aggregate_countries'))->distinct()->orderBy('country')->pluck('country'),
            'type' => $own(DB::table('releases'))->whereNotNull('type')->distinct()->orderBy('type')->pluck('type'),
            'artist' => $profileId ? collect() : DB::table('report_aggregate_artists')->distinct()->orderBy('artist_name')->limit(500)->pluck('artist_name'),
            'label' => $profileId ? collect() : collect(Cache::remember('analytics.labels', 3600, fn () => DB::table('report_rows')->where('status', 'finalized')->whereNotNull('label_name')->where('label_name', '!=', '')->distinct()->orderBy('label_name')->limit(300)->pluck('label_name')->all())),
        ];
    }

    /** Top five tracks by streams in a window; with a row source (any filter) the finalized report rows are used. */
    private function topTracks(?int $profileId, ?array $w, ?\Closure $rows, string $rev, bool $limit = true)
    {
        $q = $rows
            ? $rows($w)->whereNotNull('r.trackid')
            : DB::table('report_aggregate_tracks as r')
                ->when($profileId, fn ($q) => $q->where('r.profileid', $profileId))
                ->when($w, fn ($q) => $q->whereBetween('r.sales_month', [$w[0]->toDateString(), $w[1]->copy()->endOfMonth()->toDateString()]));
        $q->join('tracks', 'tracks.id', '=', 'r.trackid')
            ->selectRaw("tracks.id, tracks.title name, tracks.primaryartists, COALESCE(SUM(r.quantity),0) streams, COALESCE(SUM(r.$rev),0) revenue")
            ->groupBy('tracks.id', 'tracks.title', 'tracks.primaryartists')->orderByDesc('streams');

        return ($limit ? $q->limit(5) : $q)->get()->keyBy('id');
    }
}
