{{-- Frame shared by the article screens of the landing page panel. --}}
<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Artikel') }} | SoundFresh</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/sf-landing-admin.css') }}?v={{ filemtime(public_path('css/sf-landing-admin.css')) }}" rel="stylesheet">
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') === 'light' ? 'light' : 'dark';</script>
    @stack('head')
</head>
<body>
<div class="shell">
    <aside>
        <img src="{{ asset('images/logo-putih.webp') }}" alt="SoundFresh" class="logo">
        <p class="who">{{ __('Pengaturan Landing Page') }}</p>
        <nav>
            <a href="{{ route('admin.landing.index') }}">{{ __('Halaman depan') }}</a>
            <a href="{{ route('admin.articles.index') }}" aria-current="true">{{ __('Artikel') }}</a>
        </nav>
        <a class="back" href="{{ route('admin.home') }}">{{ __('Kembali ke Admin') }}</a>
    </aside>
    <main>
        <div class="bar">
            <h1>@yield('heading')</h1>
            <div class="actions">@yield('actions')</div>
        </div>
        @if (session('status'))<p class="msg ok" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<p class="msg err" role="alert">{{ $errors->first() }}</p>@endif
        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
