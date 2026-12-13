<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use App\Services\KpiService;
use App\Services\OverviewAnalytics;
use App\Services\OverviewExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $analytics, OverviewAnalytics $overview, OverviewExport $export, KpiService $kpis): mixed
    {
        $range = (string) $request->query('range', '6');
        if ($range === 'custom') {
            $range = $request->query('from').':'.$request->query('to');
        }
        $range = OverviewAnalytics::range($range);
        $platform = $request->only(OverviewAnalytics::FILTERS);

        if (in_array($request->query('export'), ['csv', 'xlsx', 'pdf'], true)) {
            return $export->response($overview->build(null, $range, $platform), true, $request->query('export'));
        }

        $d = $analytics->build($range);

        return view('admin.analytics.index', [
            'd' => $d,
            'kpi' => $kpis->report($d),
            'ov' => $overview->build(null, $range, $platform),
            'exports' => $export->history('admin'),
            'competitors' => config('analytics.competitors'),
            'strategy' => config('analytics.strategy'),
        ]);
    }

    public function saveKpi(Request $request, KpiService $kpis): RedirectResponse
    {
        $kpis->save($request->validate(KpiService::rules()));

        return redirect(route('admin.analytics.index').'#kpi')->with('kpi_saved', true);
    }
}
