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
    public function build(Request $request, bool $platform): array
    {
        $user = current_user();
        // Money and streams of other people need view-reporting; a person always sees their own.
        $money = !$platform || Gate::check('view-reporting');
        $profileId = $platform ? null : $user->profile->id;
        $own = fn ($query) => $query->when(!$platform, fn ($q) => $q->where('profileid', $profileId));
        // Staff without view-releases-all never see unreleased work; without view-releases, no release list at all.
        $showReleases = !$platform || Gate::check('view-releases');
        $releasedOnly = $platform && !Gate::check('view-releases-all');
        $releases = fn () => $own(Release::query())->when($releasedOnly, fn ($q) => $q->where('status', 'released'));
        $reports = fn () => $own(DB::table('report_aggregate_monthly'));

        // Last six sales months that have data, oldest first. Report dates can fall on any day, so group by month.
        $months = $reports()
            ->selectRaw("DATE_FORMAT(sales_month, '%Y-%m-01') as month, SUM(quantity) as streams, SUM(client_rupiah_exact) as revenue")
            ->groupByRaw("DATE_FORMAT(sales_month, '%Y-%m-01')")->orderByDesc('month')->limit(6)->get()->reverse()->values();
        if (!$money) {
            $months = collect(range(5, 0))->map(fn ($back) => (object) ['month' => now()->startOfMonth()->subMonths($back)->toDateString(), 'streams' => 0, 'revenue' => 0]);
        }
        $labels = $months->map(fn ($row) => Carbon::parse($row->month)->locale(app()->getLocale())->isoFormat('MMM YYYY'));
        $released = $releases()->where('status', 'released');
        $newReleases = $months->map(fn ($row) => $releases()->whereYear('created_at', Carbon::parse($row->month)->year)
            ->whereMonth('created_at', Carbon::parse($row->month)->month)->count());

        $newTracks = $months->map(fn ($row) => $own(Track::query())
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
                'value' => $own(Track::query())->count(), 'added' => $own(Track::query())->where('created_at', '>=', $week)->count()],
        ];
        if ($platform && Gate::check('view-users')) {
            $artists = fn () => DB::table('user_profiles')->where('status', 'verified');
            $cards[] = ['label' => __('Total Artists'), 'icon' => 'group', 'tone' => 'violet',
                'value' => $artists()->count(), 'added' => $artists()->where('created_at', '>=', $week)->count()];
        }
        $cards[] = ['label' => __('Active Releases'), 'icon' => 'album', 'tone' => 'blue',
            'value' => (clone $released)->count(), 'added' => (clone $released)->where('verified_at', '>=', $week)->count()];
        if ($money) {
            $cards[] = ['label' => __('Total Streams'), 'icon' => 'headphones', 'tone' => 'green',
                'value' => (int) $reports()->sum('quantity'), 'change' => $change('streams')];
            $cards[] = ['label' => __('Estimated Royalty'), 'icon' => 'paid', 'tone' => 'pink', 'money' => true,
                'value' => (float) $reports()->sum('client_rupiah_exact'), 'change' => $change('revenue')];
        }

        $groups = [
            'released' => ['released'],
            'processing' => ['pending', 'review', 'uploading'],
            'revision' => ['revision'],
            'rejected' => ['rejected'],
        ];
        $byStatus = $releases()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $distribution = collect($groups)->map(fn ($statuses) => (int) $byStatus->only($statuses)->sum());

        $filter = in_array($request->query('releases'), ['processing', 'released', 'rejected'], true) ? $request->query('releases') : 'all';
        $recentReleases = $showReleases
            ? $releases()->with('thumbnail')->where('status', '!=', 'draft')
                ->when($filter !== 'all', fn ($q) => $q->whereIn('status', $groups[$filter]))
                ->latest('created_at')->limit(10)->get()
            : collect();

        // The song ranking belongs to one catalogue, so it is only shown on a person's own figures.
        $mostplayed = $platform ? collect() : DB::table('report_aggregate_tracks')->where('profileid', $profileId)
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

        return compact('platform', 'money', 'showReleases', 'releasedOnly', 'cards', 'chart', 'distribution', 'filter', 'recentReleases', 'mostplayed', 'announcements', 'tasks', 'notifications');
    }
}
