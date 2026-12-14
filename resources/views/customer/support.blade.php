@extends('layouts.app')
@section('title')
{{ __('Help') }}
@endsection

@section('content')
<div class="cs has-chat">
    <div class="cs-top">
        <div>
            <h1>{{ __('Help') }}</h1>
            <p>{{ __('Chat with the SoundFresh team.') }}</p>
        </div>
        <a class="cs-link" href="{{ route('support.index') }}">{{ __('All conversations') }}</a>
    </div>
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
    <section class="cs-col cs-chat cs-support">
        <div class="cs-msgs" id="cs-msgs" aria-live="polite">@include('customer._support_messages')</div>
        @if ($closed)
            <div class="cs-closed">
                <p><b>{{ __('This chat is finished.') }}</b></p>
                @if ($canRate)
                    <form class="cs-acts" method="POST" action="{{ route('support.send', $chat->id) }}">
                        @csrf
                        <span>{{ __('Rate our service:') }}</span>
                        @foreach (range(1, 5) as $n)<button type="submit" class="cs-link" name="body" value="{{ $n }}">{{ $n }}</button>@endforeach
                    </form>
                @endif
                <div class="cs-acts">
                    <form method="POST" action="{{ route('support.reopen', $chat->id) }}">
                        @csrf
                        <button type="submit" class="cs-link">{{ __('Continue chat') }}</button>
                    </form>
                    <a class="cs-link" href="{{ route('support.create') }}">{{ __('New chat') }}</a>
                </div>
            </div>
        @else
        <form class="cs-cmp" method="POST" action="{{ $chat ? route('support.send', $chat->id) : route('support.store') }}">
            @csrf
            @include('crm._quoting')
            <label class="visually-hidden" for="cs-body">{{ __('Message') }}</label>
            <textarea id="cs-body" name="body" rows="5" maxlength="4000" required placeholder="{{ __('Write a message...') }}"></textarea>
            <div class="cs-attach">
                @foreach ($attach as $label => $items)
                    <div class="dropup">
                        <button type="button" class="cs-link" data-bs-toggle="dropdown" aria-expanded="false">{{ $label }}</button>
                        <ul class="dropdown-menu">
                            @forelse ($items ?? [] as $item)
                                <li><button type="button" class="dropdown-item text-truncate" data-attach="{{ $item['text'] }}">{{ $item['title'] }}</button></li>
                            @empty
                                <li><span class="dropdown-item-text">{{ __('Nothing yet.') }}</span></li>
                            @endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
            <button type="submit" class="cs-send" aria-label="{{ __('Send') }}"><span class="material-icons-outlined">send</span></button>
        </form>
        @endif
    </section>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush

@push('script')
<script>
(function () {
    const box = document.getElementById('cs-msgs');
    box.scrollTop = box.scrollHeight;
    const body = document.getElementById('cs-body'), closed = @json($closed);
    document.querySelectorAll('[data-attach]').forEach((b) => b.addEventListener('click', () => {
        body.value = (body.value.trim() ? body.value.trimEnd() + '\n\n' : '') + b.dataset.attach + '\n';
        body.focus();
    }));
    @if ($chat)
    setInterval(async () => {
        if (document.visibilityState !== 'visible') return;
        try {
            const res = await fetch(@json(route('support.poll', $chat->id)), { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (data.closed !== closed) { location.reload(); return; }
            const stick = box.scrollHeight - box.scrollTop - box.clientHeight < 120, html = data.html;
            if (box.dataset.html !== html) {
                const before = box.querySelectorAll('.cs-b.in').length;
                box.dataset.html = html; box.innerHTML = html;
                if (box.querySelectorAll('.cs-b.in').length > before) window.sfBell?.();
                if (stick) box.scrollTop = box.scrollHeight;
            }
        } catch (err) { /* offline: try again next tick */ }
    }, 7000);
    @endif
})();
</script>
@endpush
