@extends('layouts.app')
@section('title')
{{ __('Team chat') }}
@endsection

@section('content')
<div class="cs {{ $current ? 'has-chat' : '' }}">
    <div class="cs-top">
        <div>
            <h1>{{ __('Team chat') }}</h1>
            <p>{{ __('Private messages between staff.') }}</p>
        </div>
    </div>
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
    <div class="cs-grid cs-team">
        <section class="cs-col cs-side">
            <div class="cs-list">
                @forelse ($staff as $s)
                    <a class="cs-rel {{ $current?->id === $s->id ? 'is-on' : '' }}" href="{{ route('crm.team', ['u' => $s->id]) }}">
                        <b>{{ $s->name }}</b>
                        @if (($unread[$s->id] ?? 0) && $current?->id !== $s->id)<span class="cs-pill is-hi">{{ $unread[$s->id] }}</span>@endif
                    </a>
                @empty
                    <p class="cs-none">{{ __('No other staff yet.') }}</p>
                @endforelse
            </div>
        </section>
        <section class="cs-col cs-chat">
            @if ($current)
                <div class="cs-closed"><p><b>{{ $current->name }}</b></p></div>
                <div class="cs-msgs" id="cs-msgs" aria-live="polite">@include('crm._team_messages')</div>
                <form class="cs-cmp" method="POST" action="{{ route('crm.team.send', $current->id) }}">
                    @csrf
                    @include('crm._quoting')
                    <label class="visually-hidden" for="cs-body">{{ __('Message') }}</label>
                    <textarea id="cs-body" name="body" rows="2" maxlength="4000" required placeholder="{{ __('Write a message...') }}"></textarea>
                    <button type="submit" class="cs-send" aria-label="{{ __('Send') }}"><span class="material-icons-outlined">send</span></button>
                </form>
            @else
                <p class="cs-none">{{ __('Choose a colleague on the left.') }}</p>
            @endif
        </section>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush

@if ($current)
@push('script')
<script>
(function () {
    const box = document.getElementById('cs-msgs');
    box.scrollTop = box.scrollHeight;
    setInterval(async () => {
        if (document.visibilityState !== 'visible') return;
        try {
            const res = await fetch(@json(route('crm.team.poll', $current->id)), { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const stick = box.scrollHeight - box.scrollTop - box.clientHeight < 120, html = (await res.json()).html;
            if (box.dataset.html !== html) {
                const before = box.querySelectorAll('.cs-b.in').length;
                box.dataset.html = html; box.innerHTML = html;
                if (box.querySelectorAll('.cs-b.in').length > before) window.sfBell?.();
                if (stick) box.scrollTop = box.scrollHeight;
            }
        } catch (err) { /* offline: try again next tick */ }
    }, 7000);
})();
</script>
@endpush
@endif
