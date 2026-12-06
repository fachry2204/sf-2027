<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AnalyticsService;
use App\Services\GeminiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $analytics, GeminiService $gemini): View
    {
        $data = $analytics->build((string) $request->query('range', '6'));
        $ai = json_decode((string) Setting::read('gemini_last_result'), true) ?: null;

        return view('admin.analytics.index', [
            'd' => $data, 'ai' => $ai, 'competitors' => config('analytics.competitors'),
            'aiReady' => $gemini->configured(), 'aiModel' => $gemini->model(),
            'aiLeft' => max(0, $gemini->dailyLimit() - $gemini->usedToday()),
        ]);
    }

    public function generate(Request $request, AnalyticsService $analytics, GeminiService $gemini): RedirectResponse
    {
        $range = (string) $request->input('range', '6');
        if (!$gemini->configured()) {
            return back()->with('ai_error', __('AI is not configured. Add the Gemini API key in Settings.'));
        }
        $d = $analytics->build($range);
        $facts = $analytics->forAi($d, Setting::read('gemini_include_titles') === '1');
        $lang = Setting::read('gemini_language', 'id') === 'en' ? 'English' : 'Bahasa Indonesia';
        $style = ['conservative' => 'conservative, low-risk', 'aggressive' => 'aggressive growth', 'balanced' => 'balanced'][Setting::read('gemini_style', 'balanced')] ?? 'balanced';

        $system = "You are a music-business strategist for SoundFresh, an Indonesian music aggregator (digital distribution and royalty reporting) that also offers music publishing services (copyright registration, split sheets). "
            ."Write in {$lang}. Style: {$style}. Use ONLY the numbers in the data given; never invent figures, prices or facts about competitors. "
            .'Answer with one JSON object: {"summary": string, '
            .'"aggregator": {"insights": [string], "strategy": [{"title": string, "detail": string, "kpi": string}]}, '
            .'"publishing": {"insights": [string], "strategy": [{"title": string, "detail": string, "kpi": string}]}, '
            .'"recommendations": [{"priority": "high|medium|low", "service": "aggregator|publishing", "title": string, "detail": string, "impact": string}], '
            .'"targets": [{"indicator": string, "service": "aggregator|publishing", "current": string, "target": string}]}. '
            .'Cover promotion, target audience and marketing strategy for each service, and position SoundFresh against the listed competitors.';
        $prompt = json_encode(['data' => $facts, 'competitors' => config('analytics.competitors')], JSON_UNESCAPED_UNICODE);

        try {
            $result = $gemini->generateJson($system, $prompt);
        } catch (\RuntimeException $e) {
            return back()->with('ai_error', $e->getMessage());
        }

        Setting::write('gemini_last_result', json_encode(['generated_at' => now()->toIso8601String(), 'model' => $gemini->model(), 'range' => $range, 'result' => $result], JSON_UNESCAPED_UNICODE));
        Log::info('AI analysis generated', ['userid' => current_user()->id, 'model' => $gemini->model()]);

        return back()->with('ai_ok', __('AI analysis updated.'));
    }
}
