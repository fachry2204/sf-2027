<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $analytics): View
    {
        return view('admin.analytics.index', [
            'd' => $analytics->build((string) $request->query('range', '6')),
            'competitors' => config('analytics.competitors'),
            'strategy' => config('analytics.strategy'),
        ]);
    }
}
