<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use Carbon\Carbon;

use App\Models\Track;
use App\Models\Release;
use App\Services\ArtistAnalyticsService;
use App\Services\OverviewAnalytics;
use App\Services\OverviewExport;


class AnalyticController extends Controller
{
    public function index(Request $request, ArtistAnalyticsService $svc, OverviewAnalytics $overview, OverviewExport $export)
    {
        $profileId = current_user()->profile->id;
        $d = $svc->build($profileId, (string) $request->query('range', '6'), $request->integer('release') ?: null);

        if (in_array($request->query('export'), ['csv', 'xlsx', 'pdf'], true)) {
            return $export->response($overview->build($profileId, (string) $request->query('range', '6'), $request->only(OverviewAnalytics::FILTERS)), false, $request->query('export'));
        }

        if ($request->boolean('csv')) {
            return response()->streamDownload(function () use ($d) {
                $o = fopen('php://output', 'w');
                fputcsv($o, ['Bulan', 'Stream', 'Penghasilan (Rp)']);
                foreach ($d['monthly'] as $m) {
                    fputcsv($o, [$m['label'], $m['streams'], $m['revenue']]);
                }
                fputcsv($o, []);
                fputcsv($o, ['Rilisan', 'Status', 'Stream', 'Penghasilan (Rp)']);
                foreach ($d['releases'] as $r) {
                    fputcsv($o, [$r->title, $r->status, $r->streams, $r->revenue]);
                }
                fclose($o);
            }, 'analitik-'.$d['range']['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('customer.analytic.index', [
            'd' => $d,
            'exports' => $export->history('artist'),
            'ov' => $overview->build($profileId, (string) $request->query('range', '6'), $request->only(OverviewAnalytics::FILTERS)),
        ]);
    }

    public function releaseStatistics(Request $request, $id)
    {
        $profileId = current_user()->profile->id;
        $release = Release::with(['profile', 'thumbnail', 'tracks'])->where('profileid', $profileId)->findOrFail($id);
        $trackIds = $release->tracks->pluck('id');
        $baseReportRows = DB::table('report_rows')->whereIn('trackid', $trackIds)->where('profileid', $profileId)->where('status', 'finalized');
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
            ->select('platform', DB::raw('SUM(quantity) as streams'), DB::raw('SUM(client_rupiah_exact) as earnings'), DB::raw('MAX(sales_month) as latest_report_date'))
            ->groupBy('platform')->orderByDesc('streams')->get();
        $recentPlatformRows = (clone $reportRows)
            ->select('sales_month', 'platform', DB::raw('SUM(quantity) as streams'))
            ->groupBy('sales_month', 'platform')->orderBy('sales_month')->get()
            ->groupBy('sales_month')
            ->sortKeys()
            ->slice(-12);
        $platformsByMonth = $selectedPeriodGroup === 'monthly'
            ? $recentPlatformRows
            : $recentPlatformRows->flatten(1)
                ->groupBy(function ($row) use ($selectedPeriodGroup) {
                    $date = Carbon::parse($row->sales_month);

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
            $date = Carbon::parse($periodStart);

            return match ($selectedPeriodGroup) {
                'quarterly' => 'Q'.$date->quarter.' '.$date->year,
                'semiannual' => ($date->month <= 6 ? 'Jan–Jun ' : 'Jul–Des ').$date->year,
                default => $date->locale('id')->isoFormat('MMM YY'),
            };
        })->values();
        $topPlatformsByMonth = $platformsByMonth->map(fn ($platforms) => $platforms->sortByDesc('streams')->take(3)->values());
        $topPlatformByMonth = $topPlatformsByMonth->map(fn ($platforms) => $platforms->first())->filter()->values();

        return view('admin.release-statistics', compact('release', 'totalStreams', 'totalEarnings', 'latestReportDate', 'platformPerformance', 'topPlatformByMonth', 'topPlatformsByMonth', 'platformPeriodLabels', 'availablePlatforms', 'selectedPlatform', 'selectedMonth', 'selectedQuarter', 'selectedPeriodGroup') + [
            'backRoute' => route('analytics.index'),
            'backLabel' => 'Analytics & Penghasilan',
            'releaseDetailsRoute' => route('releases.show', $release->id),
        ]);
    }

    public function get_tracks(Request $request)
    {
        try {
            $query          = Track::where('tracks.profileid', current_user()->profile->id);
            $recordsTotal   = $query->get()->count();
            $query = $query->select(
                    'tracks.id as id',
                    'tracks.title as title',
                    'tracks.primaryartists as primaryartists',
                    DB::raw('SUM(viewstbl.quantity) as views')
                )
                ->leftJoin('report_aggregate_tracks as viewstbl', 'viewstbl.trackid', '=', 'tracks.id')
                ->groupBy('tracks.id', 'tracks.title', 'tracks.primaryartists');

            // Searching
            if ($search = $request->input('search.value')) {
                $query->where(function($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%");
                });
            }

            // Sorting
            $columns        = ['title', 'views'];
            $orderColumn    = $columns[(int) $request->input('order.0.column', 1)] ?? $columns[1];
            $orderDir       = strtolower((string) (strtolower((string) $request->input('order.0.dir')) === 'asc' ? 'asc' : 'desc')) === 'asc' ? 'asc' : 'desc';
            $query->orderBy($orderColumn, $orderDir);

            // Pagination
            $recordsFiltered    = $query->get()->count();

            $data = $query
                ->skip((int) $request->input('start', 0))
                ->take((int) $request->input('length', 10))
                ->get();
            
            return response()->json([
                "draw"              => intval($request->input('draw')),
                "recordsTotal"      => $recordsTotal,
                "recordsFiltered"   => $recordsFiltered,
                "data"              => $data,
            ], 200);
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return response()->json([
                'success' => false ,
                'errors' => error_message($e)
            ], 404);
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);

            return response()->json([
                'success' => false ,
                'errors' => error_message($th)
            ], 500);
        }
    }

    public function get_artists(Request $request)
    {
        try {
            $query = DB::table('report_aggregate_artists')->where('profileid', current_user()->profile->id)
                ->select(
                    'artist_name',
                    DB::raw('SUM(quantity) as views')
                )
                ->groupBy('artist_name');
            $recordsTotal = $query->get()->count();

            // Searching
            if ($search = $request->input('search.value')) {
                $query->where(function($q) use ($search) {
                    $q->where('artist_name', 'like', "%{$search}%");
                });
            }

            // Sorting
            $columns        = ['artist_name', 'views'];
            $orderColumn    = $columns[(int) $request->input('order.0.column', 1)] ?? $columns[1];
            $orderDir       = strtolower((string) (strtolower((string) $request->input('order.0.dir')) === 'asc' ? 'asc' : 'desc')) === 'asc' ? 'asc' : 'desc';
            $query->orderBy($orderColumn, $orderDir);

            // Pagination
            $recordsFiltered    = $query->get()->count();

            $data = $query
                ->skip((int) $request->input('start', 0))
                ->take((int) $request->input('length', 10))
                ->get();
            
            return response()->json([
                "draw"              => intval($request->input('draw')),
                "recordsTotal"      => $recordsTotal,
                "recordsFiltered"   => $recordsFiltered,
                "data"              => $data,
            ], 200);
        }
        catch( \Illuminate\Database\Eloquent\ModelNotFoundException $e ) {
            Log::warning($e->getMessage(), ['stack' => $e->getTraceAsString()]);
            return response()->json([
                'success' => false ,
                'errors' => error_message($e)
            ], 404);
        }
        catch (\Throwable $th) {
            Log::error($th->getMessage(), ['stack' => $th->getTraceAsString()]);

            return response()->json([
                'success' => false ,
                'errors' => error_message($th)
            ], 500);
        }
        
    }
}
