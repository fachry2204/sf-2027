{{-- One standalone page for every error code: no layout, so it still renders when the session or database is what failed. --}}
@php
    // Unmatched URLs and maintenance mode never reach SetLocale.
    if (! request()->route()) { app()->setLocale(config('app.ui_locale')); }

    // title, text, main button, second button
    [$title, $text, $main, $second] = [
        401 => ['Not Signed In', 'You need to sign in before you can open this page.', 'login', 'back'],
        402 => ['Page Unavailable', 'This page is not available right now, but you can return to the main page.', 'home', null],
        403 => ['Access Denied', 'You do not have permission to open this page.', 'home', 'back'],
        404 => ['Page Not Found', 'The page you are looking for does not exist or has been moved.', 'home', 'back'],
        419 => ['Session Expired', 'Your session ended for security. Reload the page, then try again.', 'previous', 'login'],
        429 => ['Too Many Attempts', 'Please wait a few minutes before trying again.', 'retry', 'home'],
        500 => ['Server Error', 'Something went wrong on our side. Please try again in a moment.', 'retry', 'home'],
        503 => ['Under Maintenance', 'Soundfresh is being maintained. Please check back shortly.', 'later', null],
    ][$code];

    $buttons = [
        'login' => [__('Sign In Now'), url('/login')],
        'home' => [__('Back to Dashboard'), url('/login')],
        'back' => [__('Go Back'), 'javascript:history.back()'],
        'previous' => [__('Reload Page'), url()->previous()],
        'retry' => [__('Try Again'), 'javascript:location.reload()'],
        'later' => [__('Check Again Later'), 'javascript:location.reload()'],
    ];

    $detail = null;
    try {
        if (in_array($code, [404, 419, 500]) && auth()->user()?->can('view-logging')) {
            $detail = $exception->getMessage();
        }
    } catch (\Throwable $e) {
        // The failure being reported may be the database itself.
    }
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $code }} {{ __($title) }} | SoundFresh</title>
    <script>try { if (localStorage.theme !== 'light') document.documentElement.className = 'dk'; } catch (e) {}</script>
    <style>
        :root{--bg:#F7F8FA;--box:#fff;--line:#E8E8E8;--ink:#0f172a;--muted:#5b6675}
        .dk{--bg:#101114;--box:#15171C;--line:#292B31;--ink:#f4f4f5;--muted:#a1a7b3}
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px 14px;background:var(--bg);color:var(--ink);font:15px/1.6 Inter,system-ui,-apple-system,"Segoe UI",sans-serif}
        main{width:min(520px,100%);text-align:center;background:var(--box);border:1px solid var(--line);border-radius:24px;padding:36px 28px 30px;box-shadow:0 18px 50px rgba(15,23,42,.1)}
        .logo{height:30px;margin-bottom:22px}
        .dk .logo.lt,html:not(.dk) .logo.on-dk{display:none}
        .code{font:800 clamp(88px,24vw,132px)/1 "Plus Jakarta Sans",system-ui,sans-serif;letter-spacing:-.04em;background:linear-gradient(90deg,#ED3024,#FF9629);-webkit-background-clip:text;background-clip:text;color:transparent}
        /* Equalizer: the one music cue, still when motion is reduced. */
        .eq{display:flex;justify-content:center;align-items:flex-end;gap:4px;height:26px;margin:6px 0 18px}
        .eq i{width:5px;border-radius:3px;background:linear-gradient(#FF9629,#ED3024);transform-origin:bottom;animation:eq 1.2s ease-in-out infinite alternate}
        @keyframes eq{to{transform:scaleY(.35)}}
        @media(prefers-reduced-motion:reduce){.eq i{animation:none}}
        h1{margin:0 0 8px;font:800 22px/1.3 "Plus Jakarta Sans",system-ui,sans-serif}
        p{margin:0 auto 24px;max-width:40ch;color:var(--muted);overflow-wrap:anywhere}
        .acts{display:flex;flex-wrap:wrap;justify-content:center;gap:10px}
        a{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 22px;border:1px solid var(--line);border-radius:12px;color:var(--ink);font-weight:700;text-decoration:none}
        a.main{border:0;color:#fff;background:linear-gradient(90deg,#ED3024,#e8571f);box-shadow:0 10px 22px rgba(237,48,36,.28)}
        a:focus-visible{outline:3px solid #FF9629;outline-offset:2px}
        .detail{margin:18px 0 0;max-width:none;font-size:12px}
        @media(min-width:700px) and (min-height:700px){main{zoom:1.2}}
        @media(min-width:1100px) and (min-height:800px){main{zoom:1.35}}
        @media(max-width:480px){a{width:100%}}
    </style>
</head>
<body>
    <main>
        <img class="logo lt" src="{{ asset('images/logo-oranges.webp') }}" alt="SoundFresh">
        <img class="logo on-dk" src="{{ asset('images/logo-putih.webp') }}" alt="SoundFresh">
        <div class="code">{{ $code }}</div>
        <div class="eq" aria-hidden="true">
            @foreach ([12, 20, 26, 16, 23, 10, 18, 25, 14] as $i => $height)
                <i style="height:{{ $height }}px;animation-delay:{{ $i * -0.17 }}s"></i>
            @endforeach
        </div>
        <h1>{{ __($title) }}</h1>
        <p>{{ __($text) }}</p>
        <div class="acts">
            <a class="main" href="{{ $buttons[$main][1] }}">{{ $buttons[$main][0] }}</a>
            @if ($second)
                <a href="{{ $buttons[$second][1] }}">{{ $buttons[$second][0] }}</a>
            @endif
        </div>
        @if ($detail)
            <p class="detail"><strong>{{ __('Details:') }}</strong> <code>{{ $detail }}</code></p>
        @endif
    </main>
</body>
</html>
