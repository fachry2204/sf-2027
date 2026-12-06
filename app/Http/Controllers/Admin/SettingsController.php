<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\GeminiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class SettingsController extends Controller
{
    private const MODELS = ['gemini-2.5-flash', 'gemini-2.5-pro'];

    public function index(GeminiService $gemini): View
    {
        return view('admin.settings.index', [
            'enabled' => $gemini->enabled(), 'masked' => $gemini->maskedKey(), 'model' => $gemini->model(), 'models' => self::MODELS,
            'language' => Setting::read('gemini_language', 'id'), 'style' => Setting::read('gemini_style', 'balanced'),
            'limit' => $gemini->dailyLimit(), 'titles' => Setting::read('gemini_include_titles') === '1',
            'used' => $gemini->usedToday(), 'last' => json_decode((string) Setting::read('gemini_last_result'), true)['generated_at'] ?? null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gemini_key' => ['nullable', 'string', 'min:20', 'max:200', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'remove_key' => ['nullable', 'boolean'],
            'gemini_enabled' => ['nullable', 'boolean'],
            'gemini_model' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9.\-]*$/'],
            'gemini_language' => ['required', 'in:id,en'],
            'gemini_style' => ['required', 'in:balanced,conservative,aggressive'],
            'gemini_daily_limit' => ['required', 'integer', 'min:1', 'max:500'],
            'gemini_include_titles' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('remove_key')) {
            Setting::write('gemini_key', null);
        } elseif (!empty($data['gemini_key'])) {
            Setting::write('gemini_key', Crypt::encryptString($data['gemini_key']));
        }
        Setting::write('gemini_enabled', $request->boolean('gemini_enabled') ? '1' : '0');
        Setting::write('gemini_model', $data['gemini_model']);
        Setting::write('gemini_language', $data['gemini_language']);
        Setting::write('gemini_style', $data['gemini_style']);
        Setting::write('gemini_daily_limit', (string) $data['gemini_daily_limit']);
        Setting::write('gemini_include_titles', $request->boolean('gemini_include_titles') ? '1' : '0');

        // Never log the key itself.
        Log::info('AI settings updated', ['userid' => current_user()->id, 'key_changed' => !empty($data['gemini_key']) || $request->boolean('remove_key')]);

        return back()->with('status', __('Settings saved.'));
    }

    public function test(Request $request, GeminiService $gemini): RedirectResponse
    {
        $model = (string) $request->input('gemini_model', $gemini->model());
        if (!preg_match('/^[a-z0-9][a-z0-9.\-]*$/', $model)) {
            return back()->with('test_error', __('Invalid model name.'));
        }
        try {
            $started = microtime(true);
            $gemini->test($model);
        } catch (\RuntimeException $e) {
            return back()->with('test_error', $e->getMessage());
        }

        return back()->with('test_ok', __('Connected: :model, :s s.', ['model' => $model, 's' => number_format(microtime(true) - $started, 1)]));
    }
}
