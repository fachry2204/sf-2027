<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use App\Services\OverviewAnalytics;
use App\Services\OverviewExport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $analytics, OverviewAnalytics $overview, OverviewExport $export): mixed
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

        return view('admin.analytics.index', [
            'd' => $analytics->build($range),
            'ov' => $overview->build(null, $range, $platform),
            'exports' => $export->history('admin'),
            'competitors' => config('analytics.competitors'),
            'strategy' => config('analytics.strategy'),
        ]);
    }
}
