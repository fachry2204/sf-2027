<?php

namespace App\Services;

use App\Models\Release;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One artist's analytics: everything is scoped to a single profile id. Read-only.
 * Revenue is the artist's own share (client_rupiah_exact), never the system share.
 */
class ArtistAnalyticsService
{
    private const MIN_STREAMS = 100;

    public const RANGES = ['6', '12', 'ytd', 'all'];

    public function build(int $profileId, string $range, ?int $releaseId = null): array
    {
        $range = in_array($range, self::RANGES, true) ? $range : '6';
        // Reports arrive late: end the window at the newest month this artist actually has.
        $last = DB::table('report_aggregate_monthly')->where('profileid', $profileId)->max('sales_month');
        $to = $last ? Carbon::parse($last)->startOfMonth() : now()->startOfMonth();
        $from = match ($range) {
            '12' => $to->copy()->subMonths(11),
            'ytd' => $to->copy()->startOfYear(),
            'all' => null,
            default => $to->copy()->subMonths(5),
        };
        $months = $from ? (int) $from->diffInMonths($to) + 1 : null;
        $prev = $from ? [$from->copy()->subMonths($months), $from->copy()->subMonth()] : null;
        $window = $from ? [$from, $to] : null;

        $between = fn ($q, ?array $w) => $q->when($w, fn ($q) => $q->whereBetween('sales_month', [$w[0]->toDateString(), $w[1]->copy()->endOfMonth()->toDateString()]));
        $money = 'COALESCE(SUM(quantity),0) streams, COALESCE(SUM(client_rupiah_exact),0) revenue';
        $sum = fn (?array $w) => $between(DB::table('report_aggregate_monthly')->where('profileid', $profileId), $w)->selectRaw($money)->first();
        $now = $sum($window);
        $before = $prev ? $sum($prev) : null;
        $delta = fn ($a, $b) => (float) $b > 0 ? round(($a - $b) / $b * 100, 1) : null;
        $per1000 = fn ($row) => $row->streams > 0 ? round($row->revenue / $row->streams * 1000) : 0;

        $monthly = $between(DB::table('report_aggregate_monthly')->where('profileid', $profileId), $window)
            ->selectRaw("DATE_FORMAT(sales_month,'%Y-%m') ym, $money")->groupBy('ym')->orderBy('ym')->get()
            ->map(fn ($r) => ['label' => $this->monthLabel($r->ym), 'streams' => (int) $r->streams, 'revenue' => (float) $r->revenue])
            ->when(!$from, fn ($c) => $c->slice(-24))->values();
        $group = fn (string $table, string $col) => $between(DB::table($table)->where('profileid', $profileId), $window)
            ->selectRaw("$col name, $money")->groupBy($col)->orderByDesc('streams')->limit(8)->get();
        $platforms = $group('report_aggregate_platforms', 'platform');
        $countries = $group('report_aggregate_countries', 'country')
            ->each(fn ($row) => $row->name = \App\Helpers\CountryMatcher::name($row->name));

        $topTracks = $between(DB::table('report_aggregate_tracks as r')->where('r.profileid', $profileId), null)
            ->when($window, fn ($q) => $q->whereBetween('r.sales_month', [$from->toDateString(), $to->copy()->endOfMonth()->toDateString()]))
            ->join('tracks', 'tracks.id', '=', 'r.trackid')
            ->selectRaw('tracks.title name, COALESCE(SUM(r.quantity),0) streams')->groupBy('tracks.id', 'tracks.title')
            ->orderByDesc('streams')->limit(5)->get();

        $statusCounts = DB::table('releases')->where('profileid', $profileId)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');
        $status = collect(['pending', 'revision', 'review', 'uploading', 'released'])->mapWithKeys(fn ($s) => [$s => (int) $statusCounts->get($s, 0)]);
        $totalReleases = (int) $statusCounts->sum();

        $releases = $this->releaseTable($profileId, $window, $prev);
        $profile = DB::table('user_profiles')->where('id', $profileId)->first();
        $publishing = ($profile->feature_publishing ?? 0) ? $this->publishing($profileId) : null;

        // Default to the best-performing released release; the id is always re-checked against this profile.
        $pick = $releaseId ?: ($releases->first(fn ($r) => $r->status === 'released') ?? $releases->first())?->id;
        $selected = $pick ? Release::where('profileid', $profileId)->find($pick) : null;

        $data = [
            'range' => ['key' => $range, 'from' => $from?->format('Y-m'), 'to' => $to->format('Y-m')],
            'hasData' => $last !== null,
            'revenue' => [
                'streams' => (int) $now->streams, 'revenue' => (float) $now->revenue, 'per1000' => $per1000($now),
                'change' => ['streams' => $delta($now->streams, $before?->streams), 'revenue' => $delta($now->revenue, $before?->revenue),
                    'per1000' => $delta($per1000($now), $before ? $per1000($before) : null)],
                'allTime' => (float) DB::table('report_aggregate_monthly')->where('profileid', $profileId)->sum('client_rupiah_exact'),
                'lastMonth' => $monthly->last(),
            ],
            'monthly' => $monthly, 'platforms' => $platforms, 'countries' => $countries, 'topTracks' => $topTracks,
            'status' => $status, 'totalReleases' => $totalReleases, 'releases' => $releases,
            'selected' => $selected ? $this->releaseDetail($profileId, $selected) : null,
            'publishing' => $publishing,
        ];
        $data['insights'] = $this->insights($data, $profileId);

        return $data;
    }

    private function monthLabel(string $ym): string
    {
        return Carbon::createFromFormat('!Y-m', $ym)->locale(app()->getLocale())->isoFormat('MMM YY');
    }

    /** Releases of this artist with streams and earnings in the window, and the change against the previous window. */
    private function releaseTable(int $profileId, ?array $window, ?array $prev)
    {
        $sums = function (?array $w) use ($profileId) {
            return DB::table('release_track as rt')
                ->join('report_aggregate_tracks as r', function ($j) use ($profileId, $w) {
                    $j->on('r.trackid', '=', 'rt.track_id')->where('r.profileid', $profileId);
                    if ($w) {
                        $j->whereBetween('r.sales_month', [$w[0]->toDateString(), $w[1]->copy()->endOfMonth()->toDateString()]);
                    }
                })
                ->selectRaw('rt.release_id id, COALESCE(SUM(r.quantity),0) streams, COALESCE(SUM(r.client_rupiah_exact),0) revenue')
                ->groupBy('rt.release_id')->get()->keyBy('id');
        };
        $now = $sums($window);
        $before = $prev ? $sums($prev) : collect();

        return Release::where('profileid', $profileId)->whereNotIn('status', ['draft'])->get(['id', 'title', 'type', 'status', 'releaseon', 'primaryartists'])
            ->map(function ($r) use ($now, $before, $prev) {
                $streams = (int) ($now[$r->id]->streams ?? 0);
                $old = (int) ($before[$r->id]->streams ?? 0);
                $r->streams = $streams;
                $r->revenue = (float) ($now[$r->id]->revenue ?? 0);
                $r->change = $prev && $old > 0 ? round(($streams - $old) / $old * 100, 1) : null;

                return $r;
            })->sortByDesc('streams')->values();
    }

    private function releaseDetail(int $profileId, Release $release): array
    {
        $trackIds = DB::table('release_track')->where('release_id', $release->id)->pluck('track_id');
        $rows = fn () => DB::table('report_rows')->where('profileid', $profileId)->where('status', 'finalized')->whereIn('trackid', $trackIds);
        $money = 'COALESCE(SUM(quantity),0) streams, COALESCE(SUM(client_rupiah_exact),0) revenue';
        $total = $rows()->selectRaw($money)->first();

        return [
            'release' => $release,
            'total' => ['streams' => (int) $total->streams, 'revenue' => (float) $total->revenue,
                'per1000' => $total->streams > 0 ? round($total->revenue / $total->streams * 1000) : 0],
            'monthly' => $rows()->selectRaw("DATE_FORMAT(sales_month,'%Y-%m') ym, $money")->groupBy('ym')->orderBy('ym')->get()->slice(-12)
                ->map(fn ($r) => ['label' => $this->monthLabel($r->ym), 'streams' => (int) $r->streams])->values(),
            'platforms' => $rows()->whereNotNull('platform')->selectRaw("platform name, $money")->groupBy('platform')->orderByDesc('streams')->limit(8)->get(),
            'countries' => $rows()->whereNotNull('region')->selectRaw("region name, $money")->groupBy('region')->orderByDesc('streams')->limit(8)->get()
                ->each(fn ($row) => $row->name = \App\Helpers\CountryMatcher::name($row->name)),
            'tracks' => DB::table('tracks')->whereIn('tracks.id', $trackIds)
                ->leftJoin('report_rows as rr', function ($j) use ($profileId) {
                    $j->on('rr.trackid', '=', 'tracks.id')->where('rr.profileid', $profileId)->where('rr.status', 'finalized');
                })
                ->selectRaw('tracks.title, tracks.isrc, COALESCE(SUM(rr.quantity),0) streams, COALESCE(SUM(rr.client_rupiah_exact),0) revenue')
                ->groupBy('tracks.id', 'tracks.title', 'tracks.isrc')->orderByDesc('streams')->get(),
        ];
    }

    private function publishing(int $profileId): array
    {
        $by = DB::table('publishings')->where('profileid', $profileId)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        $done = (int) $by->get('completed', 0);
        $open = (int) $by->get('pending', 0);

        return ['total' => (int) $by->sum(), 'completed' => $done, 'inProgress' => $open, 'other' => (int) $by->sum() - $done - $open];
    }

    /** Plain-rule findings for the artist: level good | warn | info. */
    private function insights(array $d, int $profileId): array
    {
        $out = [];
        $add = function (string $level, string $title, string $text, ?string $evidence = null) use (&$out) { $out[] = compact('level', 'title', 'text', 'evidence'); };
        $fmt = fn ($n) => number_format($n, 0, ',', '.');
        $pct = fn ($n) => str_replace('.', ',', (string) abs($n)).'%';
        $r = $d['revenue'];

        // Tiny volumes swing wildly, so a percentage on them says nothing.
        if ($r['change']['streams'] !== null && $r['streams'] >= self::MIN_STREAMS) {
            $up = $r['change']['streams'] >= 0;
            $add($up ? 'good' : 'warn', $up ? __('Streams up :pct', ['pct' => $pct($r['change']['streams'])]) : __('Streams down :pct', ['pct' => $pct($r['change']['streams'])]), __(':n streams in the selected period.', ['n' => $fmt($r['streams'])]), __('Change against the previous period of equal length.'));
        }
        $released = $d['releases']->where('status', 'released');
        if ($best = $released->whereNotNull('change')->sortByDesc('change')->first()) {
            if ($best->change > 0) {
                $add('good', __('":t" grew :pct', ['t' => $best->title, 'pct' => $pct($best->change)]), __('Your fastest-growing release. Keep it going with short clips on TikTok or Instagram.'), __(':n streams in the period', ['n' => $fmt($best->streams)]));
            }
        }
        if ($worst = $released->whereNotNull('change')->sortBy('change')->first()) {
            if ($worst->change <= -20) {
                $add('warn', __('":t" fell :pct', ['t' => $worst->title, 'pct' => $pct($worst->change)]), __('Consider promoting it again or adding it to playlists.'));
            }
        }
        if (($n = (int) $d['status']['revision']) > 0) {
            $add('warn', __(':n releases need a revision', ['n' => $n]), __('Fix them so they can go live.'));
        }
        if ($top = $d['countries']->first()) {
            $total = max(1, $d['countries']->sum('streams'));
            $share = round($top->streams / $total * 100);
            $add('info', __(':share% of listeners are in :c', ['share' => $share, 'c' => $top->name]), __('Other countries are room to grow: try targeted promotion there.'), __(':a of :b streams in the top countries', ['a' => $fmt($top->streams), 'b' => $fmt($total)]));
        }
        if ($r['change']['per1000'] !== null && $r['change']['per1000'] <= -5) {
            $add('info', __('Earning per 1,000 streams fell :pct', ['pct' => $pct($r['change']['per1000'])]), __('This depends on the mix of platforms and countries, not only on how much you are played.'));
        }
        $lastRelease = DB::table('releases')->where('profileid', $profileId)->where('status', 'released')->max('releaseon');
        if ($lastRelease && Carbon::parse($lastRelease)->lt(now()->subDays(90))) {
            $add('warn', __('No new release in 90 days'), __('Active artists tend to release every 1 to 2 months.'));
        }

        return $out;
    }
}
