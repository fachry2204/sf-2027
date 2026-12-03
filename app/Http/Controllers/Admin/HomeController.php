<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Release;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function index(\App\Services\OverviewData $overview)
    {
        // Same overview as a customer's, with platform figures. Indonesian until a language is picked.
        if (!request()->hasCookie(\App\Http\Middleware\SetLocale::COOKIE)) {
            app()->setLocale('id');
        }
        return view('customer.index', $overview->build(request(), true));
    }

    public function releaseStatistics(Request $request, $id)
    {
        $release = Release::with(['profile', 'thumbnail', 'tracks'])->findOrFail($id);
        $trackIds = $release->tracks->pluck('id');

        $baseReportRows = DB::table('report_rows')
            ->whereIn('trackid', $trackIds)
            ->where('profileid', $release->profileid)
            ->where('status', 'finalized');
        $availablePlatforms = (clone $baseReportRows)->whereNotNull('platform')->distinct()->orderBy('platform')->pluck('platform');
        $selectedPlatform = $request->string('platform')->trim()->toString();
        $selectedMonth = $request->string('month')->trim()->toString();
        $selectedQuarter = $request->integer('quarter');
        $selectedPeriodGroup = $request->string('period_group')->trim()->toString();
        $selectedPeriodGroup = in_array($selectedPeriodGroup, ['monthly', 'quarterly', 'semiannual'], true)
            ? $selectedPeriodGroup
            : 'monthly';
        $reportRows = (clone $baseReportRows)
            ->when($selectedPlatform, fn ($query) => $query->where('platform', $selectedPlatform))
            ->when(preg_match('/^\d{4}-\d{2}$/', $selectedMonth), function ($query) use ($selectedMonth) {
                [$year, $month] = explode('-', $selectedMonth);
                $query->whereYear('sales_month', $year)->whereMonth('sales_month', $month);
            })
            ->when(in_array($selectedQuarter, [1, 2, 3, 4], true), fn ($query) => $query->whereRaw('QUARTER(sales_month) = ?', [$selectedQuarter]));

        $totalStreams = (clone $reportRows)->sum('quantity');
        $totalEarnings = (clone $reportRows)->sum('client_rupiah_exact');
        $latestReportDate = (clone $reportRows)->max('sales_month');

        $platformPerformance = (clone $reportRows)
            ->select(
                'platform',
                DB::raw('SUM(quantity) as streams'),
                DB::raw('SUM(client_rupiah_exact) as earnings'),
                DB::raw('MAX(sales_month) as latest_report_date')
            )
            ->groupBy('platform')
            ->orderByDesc('streams')
            ->get();

        $recentPlatformRows = (clone $reportRows)
            ->select('sales_month', 'platform', DB::raw('SUM(quantity) as streams'))
            ->groupBy('sales_month', 'platform')
            ->orderBy('sales_month')
            ->get()
            ->groupBy('sales_month')
            ->sortKeys()
            ->slice(-12);
        $platformsByMonth = $selectedPeriodGroup === 'monthly'
            ? $recentPlatformRows
            : $recentPlatformRows->flatten(1)
                ->groupBy(function ($row) use ($selectedPeriodGroup) {
                    $date = \Carbon\Carbon::parse($row->sales_month);

                    return $selectedPeriodGroup === 'quarterly'
                        ? $date->startOfQuarter()->format('Y-m-d')
                        : ($date->month <= 6 ? $date->startOfYear()->format('Y-m-d') : $date->month(7)->startOfMonth()->format('Y-m-d'));
                })
                ->map(function ($rows, $periodStart) {
                    return $rows->groupBy('platform')->map(function ($platformRows, $platform) use ($periodStart) {
                        return (object) [
                            'sales_month' => $periodStart,
                            'platform' => $platform,
                            'streams' => $platformRows->sum('streams'),
                        ];
                    })->values();
                })
                ->sortKeys();
        $platformPeriodLabels = $platformsByMonth->keys()->map(function ($periodStart) use ($selectedPeriodGroup) {
            $date = \Carbon\Carbon::parse($periodStart);

            return match ($selectedPeriodGroup) {
                'quarterly' => 'Q'.$date->quarter.' '.$date->year,
                'semiannual' => ($date->month <= 6 ? 'Jan–Jun ' : 'Jul–Des ').$date->year,
                default => $date->locale('id')->isoFormat('MMM YY'),
            };
        })->values();
        $topPlatformsByMonth = $platformsByMonth
            ->map(fn ($platforms) => $platforms->sortByDesc('streams')->take(3)->values());
        $topPlatformByMonth = $topPlatformsByMonth
            ->map(fn ($platforms) => $platforms->first())
            ->filter()
            ->values();

        return view('admin.release-statistics', compact(
            'release',
            'totalStreams',
            'totalEarnings',
            'latestReportDate',
            'platformPerformance',
            'topPlatformByMonth',
            'topPlatformsByMonth',
            'platformPeriodLabels',
            'availablePlatforms',
            'selectedPlatform',
            'selectedMonth',
            'selectedQuarter',
            'selectedPeriodGroup'
        ));
    }
}
