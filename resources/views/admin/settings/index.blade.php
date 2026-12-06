@extends('layouts.app')
@section('title')
{{ __('Settings') }}
@endsection

@section('content')
<div class="an" style="max-width:860px;margin:0 auto">
    <div class="an-top"><div><h1>{{ __('Settings') }}</h1><p class="muted">{{ __('Platform settings for administrators.') }}</p></div></div>

    @if (session('status'))<p class="an-msg ok">{{ session('status') }}</p>@endif
    @if (session('test_ok'))<p class="an-msg ok">{{ session('test_ok') }}</p>@endif
    @if (session('test_error'))<p class="an-msg err">{{ session('test_error') }}</p>@endif
    @if ($errors->any())<p class="an-msg err">{{ $errors->first() }}</p>@endif

    <form method="POST" action="{{ route('admin.settings.update') }}" class="an" autocomplete="off">
        @csrf @method('PUT')
        <div class="an-sec">
            <div class="an-bar"><div><h2>{{ __('Artificial intelligence (Gemini)') }}</h2><small>{{ __('Used for analysis and strategy suggestions on the Analytics page.') }}</small></div>
                <label class="an-sw"><span>{{ __('Enable AI') }}</span><input type="checkbox" name="gemini_enabled" value="1" @checked(old('gemini_enabled', $enabled))></label></div>
            <div class="an-fields">
                <label>{{ __('Gemini API key') }}
                    @if ($masked)<input type="text" value="{{ $masked }}" readonly aria-label="{{ __('Saved key') }}">@endif
                    <input type="password" name="gemini_key" placeholder="{{ $masked ? __('Paste a new key to replace it') : __('Paste your Gemini API key') }}" autocomplete="new-password" spellcheck="false">
                    <small>{{ __('Stored encrypted on the server. Once saved, the key is never shown again (only the first and last 4 characters).') }}</small></label>
                @if ($masked)<label class="an-sw"><input type="checkbox" name="remove_key" value="1"><span>{{ __('Remove the saved key') }}</span></label>@endif

                <div class="an-g2e">
                    <label>{{ __('Model') }}
                        <select name="gemini_model">@foreach ($models as $m)<option value="{{ $m }}" @selected(old('gemini_model', $model) === $m)>{{ $m }}</option>@endforeach
                            @if (!in_array($model, $models, true))<option value="{{ $model }}" selected>{{ $model }}</option>@endif</select>
                        <small>{{ __('Flash suits daily analysis; Pro suits quarterly reports.') }}</small></label>
                    <label>{{ __('Result language') }}
                        <select name="gemini_language">@foreach (['id' => 'Indonesia', 'en' => 'English'] as $k => $v)<option value="{{ $k }}" @selected(old('gemini_language', $language) === $k)>{{ $v }}</option>@endforeach</select>
                        <small>{{ __('Language of the analysis and suggestions.') }}</small></label>
                </div>
                <div class="an-g2e">
                    <label>{{ __('Requests per day') }}
                        <input type="number" name="gemini_daily_limit" min="1" max="500" value="{{ old('gemini_daily_limit', $limit) }}">
                        <small>{{ __('Prevents unexpected costs.') }}</small></label>
                    <label>{{ __('Advice style') }}
                        <select name="gemini_style">@foreach (['balanced' => __('Balanced'), 'conservative' => __('Conservative'), 'aggressive' => __('Aggressive (growth)')] as $k => $v)<option value="{{ $k }}" @selected(old('gemini_style', $style) === $k)>{{ $v }}</option>@endforeach</select>
                        <small>{{ __('Affects promotion and target suggestions.') }}</small></label>
                </div>
            </div>
        </div>

        <div class="an-sec">
            <div class="an-bar"><div><h2>{{ __('Data sent to the AI') }}</h2><small>{{ __('Summary figures only.') }}</small></div></div>
            <div class="an-ins">
                <div class="an-in is-good"><strong>{{ __('Sent') }}</strong><p>{{ __('Total streams, revenue (total, user, system), per platform, per country, releases per status, user counts, publishing request counts and monthly trends.') }}</p></div>
                <div class="an-in is-warn"><strong>{{ __('Not sent') }}</strong><p>{{ __('User names, emails, phone numbers, ID numbers, bank accounts, addresses and contract contents. Artist names and release titles are sent only when the option below is on.') }}</p></div>
            </div>
            <label class="an-sw" style="margin-top:14px"><input type="checkbox" name="gemini_include_titles" value="1" @checked(old('gemini_include_titles', $titles))><span>{{ __('Include the top 5 titles and artists so suggestions are more specific.') }}</span></label>
        </div>

        <div class="an-sec">
            <div class="an-bar"><div><h2>{{ __('Usage') }}</h2></div></div>
            <div class="an-g3">
                <div class="an-st"><b>{{ __('Today') }}</b><strong>{{ $used }} / {{ $limit }}</strong></div>
                <div class="an-st"><b>{{ __('Last analysis') }}</b><strong style="font-size:1.1rem">{{ $last ? \Carbon\Carbon::parse($last)->locale(app()->getLocale())->isoFormat('D MMM YYYY') : '-' }}</strong></div>
                <div class="an-st"><b>{{ __('Status') }}</b><strong style="font-size:1.1rem">{{ $enabled && $masked ? __('Active') : __('Not active') }}</strong></div>
            </div>
        </div>

        <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:flex-end">
            <button class="an-btn" type="submit" form="settings-test" @disabled(!$masked)>{{ __('Test connection') }}</button>
            <button class="an-btn is-main" type="submit">{{ __('Save settings') }}</button>
        </div>
    </form>
    <form id="settings-test" method="POST" action="{{ route('admin.settings.test') }}">@csrf</form>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-analytics.css') }}?v={{ filemtime(public_path('css/sf-analytics.css')) }}" rel="stylesheet" />
@endpush
