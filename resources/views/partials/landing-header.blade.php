@php
    // $base is '' on the landing page itself and the home URL elsewhere.
    $hasContact = $c['show_contact'] && ($c['email'] || $c['whatsapp'] || $c['address']);
@endphp
<div class="wrap">
    <header>
        <a href="{{ url('/') }}"><img src="{{ asset('images/logo-putih.webp') }}" alt="SoundFresh" width="160" height="32"></a>
        <nav aria-label="{{ __('Navigasi utama') }}">
            <a href="{{ $base }}#konten">{{ $c['nav_home'] }}</a>
            <a href="{{ $base }}#layanan">{{ $c['nav_services'] }}</a>
            @if ($base !== '')
                <a href="{{ route('landing.releases') }}" @if (($current ?? 'releases') === 'releases') aria-current="page" @endif>{{ $c['nav_releases'] }}</a>
            @elseif ($releases->isNotEmpty())
                <a href="#rilis">{{ $c['nav_releases'] }}</a>
            @endif
            @if (\App\Models\Article::latestPublished(1)->isNotEmpty())
                <a href="{{ route('articles.index') }}" @if (($current ?? '') === 'articles') aria-current="page" @endif>{{ __('Artikel') }}</a>
            @endif
            @if ($hasContact)<a href="{{ $base }}#kontak">{{ $c['nav_contact'] }}</a>@endif
        </nav>
        <div class="row">
            @php
                $flags = [
                    'id' => '<path fill="#e70011" d="M0 0h30v10H0z"/><path fill="#fff" d="M0 10h30v10H0z"/>',
                    'en' => '<path fill="#012169" d="M0 0h30v20H0z"/><path stroke="#fff" stroke-width="4" d="M0 0l30 20M30 0L0 20"/><path stroke="#c8102e" stroke-width="1.6" d="M0 0l30 20M30 0L0 20"/><path stroke="#fff" stroke-width="6.6" d="M15 0v20M0 10h30"/><path stroke="#c8102e" stroke-width="4" d="M15 0v20M0 10h30"/>',
                ];
                $langs = ['id' => 'Bahasa Indonesia', 'en' => 'English'];
                $cur = array_key_exists(app()->getLocale(), $langs) ? app()->getLocale() : 'id';
                $flag = fn ($code) => '<span class="sf-flag" aria-hidden="true"><svg viewBox="0 0 30 20" preserveAspectRatio="none" focusable="false">'.$flags[$code].'</svg></span>';
            @endphp
            <div class="lang">
                <button type="button" class="lang-cur" aria-haspopup="true" aria-expanded="false" aria-label="{{ __('Language') }}: {{ $langs[$cur] }}">{!! $flag($cur) !!}<svg class="lang-arrow" viewBox="0 0 10 6" aria-hidden="true"><path d="M1 1l4 4 4-4"/></svg></button>
                <form class="lang-menu" method="POST" action="{{ route('locale.update') }}" hidden>
                    @csrf
                    @foreach ($langs as $code => $name)
                        <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" @if ($cur === $code) aria-current="true" @endif>{!! $flag($code) !!}<span>{{ $name }}</span></button>
                    @endforeach
                </form>
            </div>
            @auth
                {{-- The login route sends a signed-in user on to their home. --}}
                <a class="btn main" href="{{ route('login') }}">Dashboard</a>
            @else
                <a class="btn" href="{{ route('login') }}">{{ $c['btn_login'] }}</a>
                <a class="btn main" href="{{ route('register') }}">{{ $c['btn_register'] }}</a>
            @endauth
        </div>
    </header>
</div>
<script>
(() => {
    const box = document.currentScript.previousElementSibling.querySelector('.lang');
    if (!box) return;
    const cur = box.querySelector('.lang-cur'), menu = box.querySelector('.lang-menu');
    const set = open => { menu.hidden = !open; cur.setAttribute('aria-expanded', open); };
    cur.addEventListener('click', () => set(menu.hidden));
    document.addEventListener('click', e => { if (!box.contains(e.target)) set(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { set(false); cur.focus(); } });
})();
</script>
