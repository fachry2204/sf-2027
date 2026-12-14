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
    @if (session('status'))<p class="cs-msg ok" role="status">{{ session('status') }}</p>@endif
    <section class="cs-col cs-chat cs-support">
        <div class="cs-msgs" id="cs-msgs" aria-live="polite">@include('customer._support_messages')</div>
        @if ($canRate)
            <form class="cs-rate" method="POST" action="{{ route('support.rate', $chat->id) }}">
                @csrf
                <span>{{ __('Rate our service:') }}</span>
                {{-- Listed 5 to 1 and shown reversed, so CSS can light every star up to the chosen one. --}}
                <span class="cs-stars" role="radiogroup" aria-label="{{ __('Rate our service:') }}">
                    @foreach (range(5, 1) as $n)<input type="radio" name="rating" id="cs-star{{ $n }}" value="{{ $n }}" required><label for="cs-star{{ $n }}" title="{{ __('Rating :n of 5', ['n' => $n]) }}"><span aria-hidden="true">&#9733;</span><span class="visually-hidden">{{ __('Rating :n of 5', ['n' => $n]) }}</span></label>@endforeach
                </span>
                <textarea name="note" rows="2" maxlength="500" aria-label="{{ __('Message for SoundFresh (optional)') }}" placeholder="{{ __('Message for SoundFresh (optional)') }}"></textarea>
                <button type="submit" class="cs-link">{{ __('Send rating') }}</button>
            </form>
        @endif
        @if ($closed)
            <div class="cs-closed">
                <p><b>{{ __('This chat is finished.') }}</b></p>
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
                        <button type="button" class="cs-link" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">{{ $label }}</button>
                        <div class="dropdown-menu cs-pick">
                            @if (count($items ?? []))
                                <input type="search" class="cs-pick-q" placeholder="{{ __('Search...') }}" aria-label="{{ __('Search') }} {{ $label }}" autocomplete="off">
                                <ul class="cs-pick-list">
                                    @foreach ($items as $item)
                                        <li @if ($loop->index >= 5) hidden @endif><button type="button" class="dropdown-item text-truncate" data-attach="{{ $item['text'] }}">{{ $item['title'] }}</button></li>
                                    @endforeach
                                </ul>
                                <p class="cs-pick-none" hidden>{{ __('No matches.') }}</p>
                                <nav class="cs-pick-pages" aria-label="{{ __('Pages') }}"></nav>
                            @else
                                <span class="dropdown-item-text">{{ __('Nothing yet.') }}</span>
                            @endif
                        </div>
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
    const body = document.getElementById('cs-body'), closed = @json($closed), rate = @json($canRate);
    document.querySelectorAll('[data-attach]').forEach((b) => b.addEventListener('click', () => {
        body.value = (body.value.trim() ? body.value.trimEnd() + '\n\n' : '') + b.dataset.attach + '\n';
        body.focus();
        bootstrap.Dropdown.getInstance(b.closest('.dropup').querySelector('[data-bs-toggle]'))?.hide();
    }));
    // Five per page; every typed word must be somewhere in the item (title, UPC, ISRC, date...).
    document.querySelectorAll('.cs-pick').forEach((pick) => {
        const q = pick.querySelector('.cs-pick-q');
        if (!q) return;
        const pages = pick.querySelector('.cs-pick-pages');
        const items = [...pick.querySelectorAll('li')].map((li) => ({ li, text: (li.textContent + ' ' + li.firstElementChild.dataset.attach).toLowerCase() }));
        const show = (page) => {
            const words = q.value.toLowerCase().split(/\s+/).filter(Boolean);
            const found = items.filter((i) => words.every((w) => i.text.includes(w)));
            const last = Math.max(1, Math.ceil(found.length / 5));
            items.forEach((i) => { i.li.hidden = true; });
            found.slice((page - 1) * 5, page * 5).forEach((i) => { i.li.hidden = false; });
            pick.querySelector('.cs-pick-none').hidden = found.length > 0;
            const from = Math.max(1, Math.min(page - 2, last - 4));
            pages.replaceChildren(...(last < 2 ? [] : Array.from({ length: Math.min(5, last) }, (_, n) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = from + n;
                if (from + n === page) b.setAttribute('aria-current', 'page');
                b.onclick = (e) => { e.stopPropagation(); show(from + n); pages.querySelector('[aria-current]')?.focus(); };
                return b;
            })));
        };
        q.addEventListener('input', () => show(1));
        q.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
        show(1);
    });
    @if ($chat)
    setInterval(async () => {
        if (document.visibilityState !== 'visible') return;
        try {
            const res = await fetch(@json(route('support.poll', $chat->id)), { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (data.closed !== closed || data.rate !== rate) { location.reload(); return; }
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
