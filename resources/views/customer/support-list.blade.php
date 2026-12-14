@extends('layouts.app')
@section('title')
{{ __('Help') }}
@endsection

@section('content')
<div class="cs">
    <div class="cs-top">
        <div>
            <h1>{{ __('Help') }}</h1>
            <p>{{ __('Your conversations with the SoundFresh team.') }}</p>
        </div>
        <a class="cs-link" href="{{ route('support.create') }}">{{ __('New conversation') }}</a>
    </div>
    <section class="cs-tile">
        @forelse ($chats as $c)
            <a class="cs-rel" href="{{ route('support.show', $c->id) }}">
                <span class="cs-hist">
                    <b>{{ $c->last_preview }}</b>
                    <small>{{ $c->last_message_at?->copy()->setTimezone('Asia/Jakarta')->translatedFormat('j M Y, H:i') }}</small>
                </span>
                <span class="cs-pill" style="--p:{{ $c->status === 'done' ? '#64748b' : '#22c55e' }}">{{ $c->status === 'done' ? __('Resolved') : __('Active') }}</span>
            </a>
        @empty
            <p class="cs-none">{{ __('No conversations yet. Start one with the button above.') }}</p>
        @endforelse
    </section>
    {{ $chats->links('pagination::bootstrap-5') }}
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush
