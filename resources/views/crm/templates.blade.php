@extends('layouts.app')
@section('title')
{{ __('Quick replies') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ __('Quick replies') }}</h1>
            <p>{{ __('Ready-made texts staff can drop into a chat.') }}</p>
        </div>
    </div>
    @if (session('status'))<p class="cs-msg ok" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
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
