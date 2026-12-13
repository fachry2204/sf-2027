<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\LandingSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class LandingPageController extends Controller
{
    public function index(LandingSettings $settings)
    {
        $stored = $settings->stored();

        return view('admin.landing.index', [
            'sections' => $settings->sections(),
            'content' => $settings->content($stored),
            'featured' => $settings->featured($stored),
            // shortcut: every published release goes into the picker; switch to a search endpoint past a few thousand.
            'options' => LandingSettings::newestFirst(LandingSettings::publicReleases())
                ->get(['id', 'title', 'primaryartists']),
        ]);
    }

    public function update(Request $request, LandingSettings $settings)
    {
        $rules = ['featured' => ['nullable', 'string', 'max:500']];
        foreach ($settings->fields() as $name => [, $type]) {
            $rules[$name] = match ($type) {
                'toggle' => ['nullable', 'in:0,1'],
                'number' => ['nullable', 'integer', 'between:3,12'],
                'textarea', 'lines' => ['nullable', 'string', 'max:600'],
                default => ['nullable', 'string', 'max:200'],
            };
        }
        $rules['email'] = ['nullable', 'email', 'max:120'];
        $rules['whatsapp'] = ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 \-]{8,}$/'];
        $data = $request->validate($rules, [], array_map(fn ($f) => $f[0], $settings->fields()));

        if (array_key_exists('featured', $data)) {
            // The picker sends "123 | Title"; only the leading ID counts.
            $featured = null;
            if ($data['featured'] !== null) {
                $featured = preg_match('/^\s*(\d+)\b/', $data['featured'], $m) ? (int) $m[1] : 0;
                if (! LandingSettings::publicReleases()->whereKey($featured)->exists()) {
                    throw ValidationException::withMessages(['featured' => __('Choose a published release from the list.')]);
                }
            }
            Setting::write('landing.featured', $featured === null ? null : (string) $featured);
        }
        $settings->save($data);
        Log::info('Landing page settings saved.', ['user' => $request->user()->id]);

        return back()->with('status', __('Landing page saved.'));
    }
}
