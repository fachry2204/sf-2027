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
    </div>
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
    <section class="cs-col cs-chat cs-support">
        <div class="cs-msgs" id="cs-msgs" aria-live="polite">@include('customer._support_messages')</div>
        <form class="cs-cmp" method="POST" action="{{ route('support.store') }}">
            @csrf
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
    const body = document.getElementById('cs-body');
    document.querySelectorAll('[data-attach]').forEach((b) => b.addEventListener('click', () => {
        body.value = (body.value.trim() ? body.value.trimEnd() + '\n\n' : '') + b.dataset.attach + '\n';
        body.focus();
    }));
    setInterval(async () => {
        if (document.visibilityState !== 'visible') return;
        try {
            const res = await fetch(@json(route('support.poll')), { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const stick = box.scrollHeight - box.scrollTop - box.clientHeight < 120, html = (await res.json()).html;
            if (box.dataset.html !== html) { box.dataset.html = html; box.innerHTML = html; if (stick) box.scrollTop = box.scrollHeight; }
        } catch (err) { /* offline: try again next tick */ }
    }, 7000);
})();
</script>
@endpush
