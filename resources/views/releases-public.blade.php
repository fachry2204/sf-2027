<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    @php
        // Page and letter are their own pages; search results stay out of the index.
        $canonical = route('landing.releases', array_filter(['huruf' => $letter, 'page' => $releases->currentPage() > 1 ? $releases->currentPage() : null]));
        $suffix = ($letter !== '' ? ' '.__('huruf').' '.$letter : '').($releases->currentPage() > 1 ? ' - '.__('halaman').' '.$releases->currentPage() : '');
    @endphp
    @include('partials.landing-seo', ['title' => __('Rilis musik artis Indonesia').$suffix.' | SoundFresh',
        'description' => __('Daftar lagu dan album yang sudah tayang lewat SoundFresh, aggregator musik Indonesia.').$suffix,
        'canonical' => $canonical, 'noindex' => $search !== ''])
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <meta name="theme-color" content="#0a0809">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/sf-landing.css') }}?v={{ filemtime(public_path('css/sf-landing.css')) }}" rel="stylesheet">
</head>
<body class="rpage">
<div class="glow glow-red" aria-hidden="true"></div>
<div class="glow glow-orange" aria-hidden="true"></div>

@include('partials.landing-header', ['base' => url('/')])

<main id="konten">
<div class="wrap rhero">
    <div>
        <span class="chip"><span class="eq" aria-hidden="true"><i></i><i></i><i></i><i></i></span>{{ $c['hero_chip'] }}</span>
        <h1>{{ __('Semua') }} <span class="hl"><em>{{ __('rilis') }}</em><svg viewBox="0 0 200 18" preserveAspectRatio="none" aria-hidden="true"><path d="M3 13C40 2 60 16 100 9s70-8 97-2"/></svg></span></h1>
        <p>{{ __('Lagu dan album yang sudah tayang dari artis SoundFresh.') }}</p>
        <form class="rel-search" method="get" role="search">
            <input type="search" name="q" autocomplete="off" aria-controls="hasil" value="{{ $search }}" maxlength="80" placeholder="{{ __('Cari judul atau artis') }}" aria-label="{{ __('Cari judul atau artis') }}">
            <button class="btn main">{{ __('Cari') }}</button>
        </form>
    </div>
    <div class="deck">
        <div class="ring r1" aria-hidden="true"></div>
        <div class="vinyl" aria-hidden="true"></div>
        <div class="card2 a3" aria-hidden="true"></div>
        <div class="card1 a2" aria-hidden="true"></div>
        <div class="card0 a1" aria-hidden="true"></div>
        <div class="float f1">{{ __('Sudah tayang') }}<b>{{ number_format($total, 0, ',', '.') }} {{ __('rilis') }}</b></div>
        <div class="float f3">{{ __('Total Album') }}<b>{{ number_format($stats['albums'], 0, ',', '.') }}</b></div>
        <div class="float f4">{{ __('Total Artis') }}<b>{{ number_format($stats['artists'], 0, ',', '.') }}</b></div>
        <div class="float f2"><div class="wave" aria-hidden="true">@foreach ([30, 55, 40, 75, 60, 35, 80, 100, 65, 45, 70, 90, 55, 38] as $h)<i style="height:{{ $h }}%"></i>@endforeach</div></div>
    </div>
</div>


<div class="wrap all">
    <div id="hasil" aria-busy="false">
    <div class="az" role="group" aria-label="{{ __('Urut menurut judul') }}">
        <a class="az-all" href="{{ route('landing.releases', array_filter(['q' => $search])) }}" @if ($letter === '') aria-current="true" @endif>{{ __('Terbaru') }}</a>
        @foreach (range('A', 'Z') as $l)
            <a href="{{ route('landing.releases', array_filter(['q' => $search, 'huruf' => $l])) }}" @if ($letter === $l) aria-current="true" @endif>{{ $l }}</a>
        @endforeach
    </div>
    <p class="count" role="status">{{ $releases->total() }} {{ __('rilis') }}</p>

    @if ($releases->isEmpty())
        <p>{{ __('Tidak ada rilis yang cocok.') }}</p>
    @else
        @include('partials.release-cards', ['releases' => $releases])
    @endif

    @if ($releases->hasPages())
        <div class="pager">
            @if ($releases->previousPageUrl())<a class="btn" href="{{ $releases->previousPageUrl() }}">{{ __('Sebelumnya') }}</a>@endif
            <span>{{ $releases->currentPage() }} / {{ $releases->lastPage() }}</span>
            @if ($releases->hasMorePages())<a class="btn" href="{{ $releases->nextPageUrl() }}">{{ __('Berikutnya') }}</a>@endif
        </div>
    @endif
    </div>
</div>
</main>

@include('partials.landing-footer', ['base' => url('/')])
@include('partials.release-dialogs')
<script>
    (function () {
        const form = document.querySelector('.rel-search'), input = form.querySelector('input'), box = document.getElementById('hasil');
        // On narrow screens the letters scroll sideways: keep the chosen one in view.
        const centre = () => {
            const az = box.querySelector('.az'), on = az && az.querySelector('[aria-current]');
            if (on) az.scrollLeft = on.offsetLeft - az.offsetLeft - az.clientWidth / 2;
        };
        // The sleeves at the top show the covers of the releases listed below, and keep changing.
        const deck = document.querySelector('.deck'), sleeves = [...deck.querySelectorAll('.card0, .card1, .card2')]
            .sort((a, b) => a.className.localeCompare(b.className)); // front first
        let covers = [], at = 0;
        const show = () => sleeves.forEach((sleeve, i) => {
            const src = covers.length > i ? covers[(at + i) % covers.length] : null;
            let img = sleeve.querySelector('img');
            if (! src) return img?.remove();
            if (! img) { img = sleeve.appendChild(new Image()); img.alt = ''; }
            if (img.getAttribute('src') === src) return;
            img.classList.add('is-loading');
            img.onload = () => img.classList.remove('is-loading');
            img.src = src;
        });
        const gather = first => {
            covers = [...box.querySelectorAll('.cover img')].map(img => img.getAttribute('src'));
            // A search starts on its best match; the plain list starts somewhere new on every visit.
            at = first || ! covers.length ? 0 : Math.floor(Math.random() * covers.length);
            show();
        };
        setInterval(() => {
            if (covers.length < 2 || document.hidden || deck.matches(':hover')) return;
            at = (at + 1) % covers.length;
            show();
        }, 3500);
        gather(input.value.trim() !== '');
        let timer, request;
        async function search() {
            const q = input.value.trim(), url = new URL(form.action || location.pathname, location.origin);
            url.search = q ? new URLSearchParams({ q }) : '';
            request?.abort();
            request = new AbortController();
            box.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(url, { signal: request.signal });
                if (! response.ok) throw new Error(response.status);
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                box.innerHTML = page.getElementById('hasil').innerHTML;
                history.replaceState(null, '', url);
                box.setAttribute('aria-busy', 'false');
                gather(q !== '');
                centre();
            } catch (e) {
                if (e.name !== 'AbortError') location.assign(url); // fall back to a normal page load
            }
        }
        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 300); });
        form.addEventListener('submit', e => { e.preventDefault(); clearTimeout(timer); search(); });
        // Typing already searches; the button is only needed without JavaScript.
        form.querySelector('button').hidden = true;
        centre();
    })();
</script>
</body>
</html>
