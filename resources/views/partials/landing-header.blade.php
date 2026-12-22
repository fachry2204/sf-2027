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
            <form class="lang" method="POST" action="{{ route('locale.update') }}" aria-label="{{ __('Language') }}">
                @csrf
                @foreach (['id' => 'Bahasa Indonesia', 'en' => 'English'] as $code => $name)
                    <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" title="{{ $name }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ strtoupper($code) }}</button>
                @endforeach
            </form>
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
