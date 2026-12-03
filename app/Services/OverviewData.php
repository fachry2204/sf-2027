<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Release;
use App\Models\Track;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Figures for the overview page: either the whole platform (admin area) or one person's catalogue.
 */
class OverviewData
{
    private const MAX_MONTHS = 120; // shortcut: ten years of columns; group by year if ever longer.

    /** First days of the chosen months, oldest first; [null, null] when nothing valid is chosen. */
    private function monthRange(Request $request): array
    {
        $read = function (string $key) use ($request) {
            $value = $request->query($key);

            return is_string($value) && preg_match('/^(19|20)\d\d-(0[1-9]|1[0-2])$/', $value)
                ? Carbon::createFromFormat('!Y-m', $value) : null;
        };
        [$from, $to] = [$read('from') ?? $read('to'), $read('to') ?? $read('from')];
        if (!$from) {
            return [null, null];
        }
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        $earliest = $to->copy()->subMonths(self::MAX_MONTHS - 1);

        return [$from->lessThan($earliest) ? $earliest : $from, $to];
    }

    public function build(Request $request, bool $platform): array
    {
        $user = current_user();
        // Money and streams of other people need view-reporting; a person always sees their own.
        $money = !$platform || Gate::check('view-reporting');
        $profileId = $platform ? null : $user->profile->id;
        $own = fn ($query) => $query->when(!$platform, fn ($q) => $q->where('profileid', $profileId));
        // Optional month range for every figure: sales month for reports, creation date for catalogue.
        [$from, $to] = $this->monthRange($request);
        $within = fn ($query, string $column = 'created_at') => $query->when($from, fn ($q) => $q
            ->whereBetween($column, [$from->toDateTimeString(), $to->copy()->endOfMonth()->toDateTimeString()]));
        $tracks = fn () => $within($own(Track::query()));
        // Staff without view-releases-all never see unreleased work; without view-releases, no release list at all.
        $showReleases = !$platform || Gate::check('view-releases');
        $releasedOnly = $platform && !Gate::check('view-releases-all');
        $releases = fn () => $within($own(Release::query()))->when($releasedOnly, fn ($q) => $q->where('status', 'released'));
        $reports = fn () => $within($own(DB::table('report_aggregate_monthly')), 'sales_month');

        // "All time" draws every month from the first record to the last; without it the chart keeps six.
        $all = !$from && $request->query('range') === 'all';
        [$first, $last] = [$from, $to];
        if ($all) {
            $dates = collect([
                $reports()->min('sales_month'), $reports()->max('sales_month'),
                $releases()->min('created_at'), $releases()->max('created_at'),
                $tracks()->min('created_at'), $tracks()->max('created_at'),
            ])->filter()->map(fn ($date) => Carbon::parse($date)->startOfMonth())->sort()->values();
            if ($dates->isNotEmpty()) {
                $last = $dates->last();
                $first = $dates->first()->max($last->copy()->subMonths(self::MAX_MONTHS - 1));
            }
        }

        // Last six sales months that have data, oldest first. Report dates can fall on any day, so group by month.
        $months = $reports()
            ->selectRaw("DATE_FORMAT(sales_month, '%Y-%m-01') as month, SUM(quantity) as streams, SUM(client_rupiah_exact) as revenue")
            ->groupByRaw("DATE_FORMAT(sales_month, '%Y-%m-01')")->orderByDesc('month')->limit($first ? self::MAX_MONTHS : 6)->get()->reverse()->values();
        $empty = fn (string $month) => (object) ['month' => $month, 'streams' => 0, 'revenue' => 0];
        if ($first) {
            // Every month of the range gets a column, also the ones without a report.
            $byMonth = $months->keyBy('month');
            $months = collect(range(0, (int) $first->diffInMonths($last)))->map(fn ($step) => $first->copy()->addMonths($step)->toDateString())
                ->map(fn ($month) => $byMonth->get($month) ?? $empty($month));
        }
        if (!$money) {
            $months = $first ? $months->map(fn ($row) => $empty($row->month))
                : collect(range(5, 0))->map(fn ($back) => $empty(now()->startOfMonth()->subMonths($back)->toDateString()));
        }
        $labels = $months->map(fn ($row) => Carbon::parse($row->month)->locale(app()->getLocale())->isoFormat('MMM YYYY'));
        $released = $releases()->where('status', 'released');
        $newReleases = $months->map(fn ($row) => $releases()->whereYear('created_at', Carbon::parse($row->month)->year)
            ->whereMonth('created_at', Carbon::parse($row->month)->month)->count());

        $newTracks = $months->map(fn ($row) => $tracks()
            ->when($releasedOnly, fn ($q) => $q->whereHas('releases', fn ($r) => $r->where('status', 'released')))
            ->whereYear('created_at', Carbon::parse($row->month)->year)->whereMonth('created_at', Carbon::parse($row->month)->month)->count());

        // Change between the two newest months of report data, not a guess about "today".
        $change = function (string $key) use ($months) {
            if ($months->count() < 2) {
                return null;
            }
            $previous = (float) $months[$months->count() - 2]->$key;

            return $previous > 0 ? ((float) $months->last()->$key - $previous) / $previous * 100 : null;
        };
        $week = now()->subDays(7);

        $cards = [
            ['label' => __('Total Catalogue'), 'icon' => 'music_note', 'tone' => 'orange',
                'value' => $tracks()->count(), 'added' => $tracks()->where('created_at', '>=', $week)->count()],
        ];
        if ($platform && Gate::check('view-users')) {
            $artists = fn () => $within(DB::table('user_profiles')->where('status', 'verified'));
            $cards[] = ['label' => __('Total Artists'), 'icon' => 'group', 'tone' => 'violet',
                'value' => $artists()->count(), 'added' => $artists()->where('created_at', '>=', $week)->count()];
        }
        $cards[] = ['label' => __('Active Releases'), 'icon' => 'album', 'tone' => 'blue',
            'value' => (clone $released)->count(), 'added' => (clone $released)->where('verified_at', '>=', $week)->count()];
        if ($money) {
            $cards[] = ['label' => __('Total Streams'), 'icon' => 'headphones', 'tone' => 'green',
                'value' => (int) $reports()->sum('quantity'), 'change' => $change('streams')];
        }

        $byStatus = $releases()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        // Same statuses as the release list; drafts are not in distribution yet.
        $statuses = array_keys(\Illuminate\Support\Arr::except(config('release-status'), 'draft'));
        $distribution = collect($statuses)->mapWithKeys(fn ($status) => [$status => (int) $byStatus->get($status, 0)]);

        $filter = in_array($request->query('releases'), $statuses, true) ? $request->query('releases') : 'all';
        $recentReleases = $showReleases
            ? $releases()->with('thumbnail')->where('status', '!=', 'draft')
                ->when($filter !== 'all', fn ($q) => $q->where('status', $filter))
                ->latest('created_at')->limit(10)->get()
            : collect();

        // The song ranking belongs to one catalogue, so it is only shown on a person's own figures.
        $mostplayed = $platform ? collect() : DB::table('report_aggregate_tracks')->where('profileid', $profileId)
            ->when($from, fn ($q) => $within($q, 'sales_month'))
            ->selectRaw('trackid, SUM(quantity) as quantity, SUM(client_rupiah_exact) as revenue')
            ->groupBy('trackid')->orderByDesc('quantity')->limit(5)->get()
            ->map(fn ($row) => ($track = Track::where('id', $row->trackid)->where('profileid', $profileId)->first())
                ? ['track' => $track, 'streams' => $row->quantity, 'revenue' => $row->revenue] : null)
            ->filter()->values();

        // Active announcements (current date between start_date and end_date)
        $announcements = Announcement::whereDate('start_date', '<=', Carbon::today())
            ->whereDate('end_date', '>=', Carbon::today())
            ->orderBy('created_at', 'desc')
            ->get();

        $chart = [
            'labels' => $labels,
            'streams' => $months->map(fn ($row) => (int) $row->streams),
            'revenue' => $months->map(fn ($row) => round($row->revenue)),
            'releases' => $newReleases,
            'tracks' => $newTracks,
            'names' => ['streams' => 'Streams', 'revenue' => __('Royalty (Rp)'), 'releases' => __('New releases'), 'tracks' => __('New tracks')],
        ];
        $tasks = [
            'review' => $platform && !$releasedOnly && $showReleases ? (int) $byStatus->get('pending', 0) + (int) $byStatus->get('review', 0) : 0,
            'revision' => $showReleases && !$releasedOnly ? (int) $byStatus->get('revision', 0) : 0,
        ];
        $notifications = $user->notifications()->limit(3)->get();

        $range = ['from' => $from?->format('Y-m'), 'to' => $to?->format('Y-m'), 'all' => $all,
            'label' => $from ? $from->locale(app()->getLocale())->isoFormat('MMM YYYY')
                .($from->equalTo($to) ? '' : ' – '.$to->locale(app()->getLocale())->isoFormat('MMM YYYY'))
                : ($all ? __('All time') : __('Last 6 months'))];

        return compact('range', 'platform', 'money', 'showReleases', 'releasedOnly', 'cards', 'chart', 'distribution', 'filter', 'recentReleases', 'mostplayed', 'announcements', 'tasks', 'notifications');
    }
}
