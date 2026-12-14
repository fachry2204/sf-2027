@extends('layouts.app')
@section('title')
{{ __('CRM settings') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ __('CRM settings') }}</h1>
            <p>{{ __('Business hours, rating question and quick replies.') }}</p>
        </div>
    </div>
    @if (session('status'))<p class="cs-msg ok" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
    <section class="cs-tile">
        <form class="cs-tpl" method="POST" action="{{ route('crm.settings.hours') }}">
            @csrf @method('PUT')
            <h2>{{ __('Business hours (WIB)') }}</h2>
            <label class="cs-opt"><input type="checkbox" class="form-check-input" name="hours_on" value="1" @checked($settings['hours_on'])> {{ __('Send an automatic reply outside business hours') }}</label>
            <div class="cs-filter">
                @foreach ([1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')] as $n => $day)
                    <label class="cs-opt"><input type="checkbox" class="form-check-input" name="days[]" value="{{ $n }}" @checked(in_array($n, $settings['days']))> {{ $day }}</label>
                @endforeach
            </div>
            <div class="cs-filter">
                <label class="cs-opt">{{ __('Opens') }} <input type="time" name="open" value="{{ $settings['open'] }}" required></label>
                <label class="cs-opt">{{ __('Closes') }} <input type="time" name="close" value="{{ $settings['close'] }}" required></label>
            </div>
            <textarea name="away" rows="2" maxlength="1000" required aria-label="{{ __('Automatic reply') }}">{{ $settings['away'] }}</textarea>
            <label class="cs-opt"><input type="checkbox" class="form-check-input" name="rating_on" value="1" @checked($settings['rating_on'])> {{ __('Ask for a rating when a chat is resolved') }}</label>
            <textarea name="rating" rows="2" maxlength="1000" required aria-label="{{ __('Rating question') }}">{{ $settings['rating'] }}</textarea>
            <button type="submit" class="cs-link">{{ __('Save') }}</button>
        </form>
    </section>
    <h2 class="cs-h2">{{ __('Quick replies') }}</h2>
    <div class="cs-two">
        @foreach ($templates->prepend(null) as $t)
            <section class="cs-tile">
                <form class="cs-tpl" method="POST" action="{{ $t ? route('crm.templates.update', $t) : route('crm.templates.store') }}">
                    @csrf @if ($t) @method('PUT') @else <h2>{{ __('New quick reply') }}</h2> @endif
                    <input name="label" value="{{ $t?->label }}" maxlength="80" required aria-label="{{ __('Title') }}" placeholder="{{ __('Title') }}">
                    <textarea name="body" rows="3" maxlength="4000" required aria-label="{{ __('Message') }}" placeholder="{{ __('Message') }}">{{ $t?->body }}</textarea>
                    <button type="submit" class="cs-link">{{ __('Save') }}</button>
                </form>
                @if ($t)
                    <form method="POST" action="{{ route('crm.templates.destroy', $t) }}" onsubmit="return confirm(@js(__('Delete this quick reply?')))">
                        @csrf @method('DELETE')
                        <button type="submit" class="cs-del">{{ __('Delete') }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush
