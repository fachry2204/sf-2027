{{--
    Shared error page. Standalone on purpose: no app layout, no database needed to render it,
    so it still works when the error itself is a database or session failure.
    Expects: $code, $title, $lead, $steps [[bold, rest], ...], $actions ['home'|'back'|'reload'|'login'|'retry', ...], $hint (optional)
--}}
@php
    $ref = \App\Support\ErrorRef::get();
    try { $user = auth()->user(); } catch (\Throwable) { $user = null; }
    $isAdmin = $user instanceof \App\Models\User\Admin;
    [$homeLabel, $homeUrl] = ! $user ? ['Ke halaman masuk', route('login')]
        : ($isAdmin ? ['Buka beranda admin', route('admin.home')] : ['Buka beranda', route('home')]);
    $account = ! $user ? 'Belum masuk' : ($isAdmin ? 'admin' : 'pengguna');

    try {
        $appName = app_name();
        $logoDark = app_logo('dark');
        $logoLight = app_logo('light');
    } catch (\Throwable) {
        $appName = 'Dimensi Suara';
        $logoDark = $logoLight = '';
    }
    $hasLogo = $logoDark !== '' && ! str_starts_with($logoDark, 'data:');

    $canSeeMessage = false;
    try { $canSeeMessage = $user && \Illuminate\Support\Facades\Gate::allows('view-logging'); } catch (\Throwable) {}
    $message = $canSeeMessage && isset($exception) ? trim((string) $exception->getMessage()) : '';

    // Path only (no query string), and long token-like segments are masked before anyone copies this.
    $path = request()->method().' '.preg_replace('/[0-9a-f]{8}-[0-9a-f-]{27,}|[A-Za-z0-9]{32,}/', '*', request()->getPathInfo());
    $time = now()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB';

    // Same bar pattern as the approved mockup: the waveform tells the error type at a glance.
    $bars = [];
    $n = $code === '429' ? 110 : 72;
    for ($i = 0; $i < $n; $i++) {
        $v = 0.28 + 0.62 * abs(sin($i * 0.52) * sin($i * 0.17 + 0.6));
        if ($code === '404' && $i > $n * 0.38 && $i < $n * 0.58) $v = 0.04;
        if ($code === '403') $v = 0.1 + $v * 0.1;
        if ($code === '419') $v = $v * (1 - $i / $n) ** 1.6;
        if ($code === '429') $v = 0.35 + $v * 0.65;
        if ($code === '500') $v = min(1, $v * 1.9);
        $bars[] = max(3, (int) round($v * 100));
    }
    $retry = $code === '429' ? max(1, min(3600, (int) ($exception->getHeaders()['Retry-After'] ?? 30))) : null;
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $code }} {{ $title }} | {{ $appName }}</title>
<script>
    try { document.documentElement.dataset.theme = localStorage.getItem('theme') === 'light' ? 'light' : 'dark'; } catch (e) {}
</script>
<style>
:root{--canvas:#0d121b;--surface:#17202b;--soft:#111823;--border:#33404e;--text:#f5f7fa;--muted:#a9b4c2;--accent:#ff793c;--on-accent:#0d121b;--focus:#ffb08a;--note:#2a1d17}
html[data-theme="light"]{--canvas:#f4f7fb;--surface:#ffffff;--soft:#f8fafc;--border:#cbd5e1;--text:#0f172a;--muted:#475569;--accent:#c2410c;--on-accent:#ffffff;--focus:#9a3412;--note:#fff1e6}
*{box-sizing:border-box}
html{color-scheme:dark light}
body{margin:0;background:var(--canvas);color:var(--text);font-family:"Noto Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;line-height:1.6;font-size:16px}
a{color:var(--text)} a:hover{color:var(--accent)}
button,.btn{font:inherit;cursor:pointer} button:disabled{cursor:not-allowed}
:focus-visible{outline:3px solid var(--focus);outline-offset:3px;border-radius:4px}
.top{max-width:1120px;margin:0 auto;padding:22px 20px 0;display:flex;align-items:center;justify-content:space-between;gap:16px}
.logo{display:inline-flex;min-height:44px;align-items:center;text-decoration:none;font-weight:700}
.logo img{height:34px;width:auto;display:block}
.logo .l-light{display:none}
html[data-theme="light"] .logo .l-dark{display:none}
html[data-theme="light"] .logo .l-light{display:block}
.who{font-size:14px;color:var(--muted)}
main{max-width:1120px;margin:0 auto;padding:28px 20px 56px;display:grid;grid-template-columns:minmax(0,7fr) minmax(0,5fr);gap:32px;align-items:start}
.wave{grid-column:1/-1;height:84px;display:flex;align-items:flex-end;gap:3px;padding:0 0 4px;border-bottom:1px solid var(--border);overflow:hidden}
.wave span{flex:1 1 0;min-width:1px;background:var(--accent);border-radius:2px 2px 0 0}
.code{margin:8px 0 0;font-size:clamp(72px,14vw,132px);line-height:1;font-weight:800;letter-spacing:-.04em;font-variant-numeric:tabular-nums}
h1{margin:10px 0 8px;font-size:clamp(26px,4vw,36px);line-height:1.2;font-weight:700}
.lead{margin:0 0 24px;font-size:18px;color:var(--muted);max-width:56ch}
.actions{display:flex;flex-wrap:wrap;gap:12px;margin:0 0 32px}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:0 22px;border-radius:8px;border:1px solid var(--border);background:var(--surface);color:var(--text);text-decoration:none;font-weight:600}
.btn:hover{border-color:var(--accent);color:var(--text)}
.btn.primary{background:var(--accent);border-color:var(--accent);color:var(--on-accent)}
.btn.primary:hover{filter:brightness(1.08);color:var(--on-accent)}
.btn:disabled{background:var(--soft);border-color:var(--border);color:var(--muted);filter:none}
h2{margin:0 0 4px;font-size:14px;font-weight:700;letter-spacing:.02em;color:var(--muted)}
.steps{margin:8px 0 0;padding:0;list-style:none;counter-reset:s;border-top:1px solid var(--border)}
.steps li{counter-increment:s;padding:14px 0 14px 40px;border-bottom:1px solid var(--border);position:relative;max-width:60ch}
.steps li::before{content:counter(s);position:absolute;left:0;top:14px;font-weight:700;color:var(--accent);font-variant-numeric:tabular-nums;width:28px}
.steps b{font-weight:600}
aside{background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:22px}
aside h2{color:var(--text);font-size:16px;letter-spacing:0;margin-bottom:6px}
.hint{margin:0 0 16px;font-size:14px;color:var(--muted)}
dl{margin:0;display:grid;grid-template-columns:max-content 1fr;gap:10px 16px;font-size:14px}
dt{color:var(--muted)}
dd{margin:0;overflow-wrap:anywhere;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13.5px}
.contact{margin:18px 0 0;padding-top:16px;border-top:1px solid var(--border);font-size:14px;color:var(--muted)}
.note{margin-top:16px;padding:12px 14px;background:var(--note);border:1px solid var(--border);border-radius:8px;font-size:13px}
.note p{margin:0 0 6px;color:var(--muted)}
.note code{display:block;font-family:ui-monospace,Menlo,Consolas,monospace;overflow-wrap:anywhere;color:var(--text)}
footer{max-width:1120px;margin:0 auto;padding:12px 20px;border-top:1px solid var(--border);display:flex;flex-wrap:wrap;align-items:center;gap:0 24px;font-size:14px;color:var(--muted)}
footer a{color:var(--muted);min-height:44px;display:inline-flex;align-items:center}
footer a:hover{color:var(--accent)}
@media (max-width:860px){main{grid-template-columns:minmax(0,1fr);gap:24px}.actions .btn{flex:1 1 100%}.wave{height:64px;gap:2px}}
@media (prefers-reduced-motion:reduce){*{transition:none!important;animation:none!important}}
</style>
</head>
<body>
<header class="top">
    <a class="logo" href="{{ url('/') }}" aria-label="{{ $appName }}, ke beranda">
        @if ($hasLogo)
            <img class="l-dark" src="{{ $logoDark }}" alt="{{ $appName }}" height="34">
            <img class="l-light" src="{{ $logoLight }}" alt="" height="34">
        @else
            {{ $appName }}
        @endif
    </a>
    <span class="who">{{ $user ? 'Masuk sebagai '.$account : 'Belum masuk' }}</span>
</header>

<main>
    <div class="wave" aria-hidden="true">@foreach ($bars as $h)<span style="height:{{ $h }}%"></span>@endforeach</div>

    <section aria-labelledby="title">
        <p class="code" aria-label="Kode kesalahan {{ $code }}">{{ $code }}</p>
        <h1 id="title">{{ $title }}</h1>
        <p class="lead">{{ $lead }}</p>

        <div class="actions">
            @foreach ($actions as $i => $action)
                @php $primary = $i === 0 ? 'primary' : ''; @endphp
                @if ($action === 'home')
                    <a class="btn {{ $primary }}" href="{{ $homeUrl }}">{{ $homeLabel }}</a>
                @elseif ($action === 'login')
                    <a class="btn {{ $primary }}" href="{{ route('login') }}">{{ $user ? 'Masuk dengan akun lain' : 'Masuk lagi' }}</a>
                @elseif ($action === 'back')
                    <button type="button" class="btn {{ $primary }}" data-back="{{ url('/') }}">Kembali ke halaman sebelumnya</button>
                @elseif ($action === 'reload')
                    <button type="button" class="btn {{ $primary }}" onclick="location.reload()">Muat ulang halaman</button>
                @elseif ($action === 'retry')
                    <button type="button" class="btn primary" id="retry" data-seconds="{{ $retry }}" disabled>Coba lagi dalam {{ $retry }} detik</button>
                @endif
            @endforeach
        </div>

        <h2>Yang bisa Anda lakukan</h2>
        <ol class="steps">
            @foreach ($steps as [$lead_in, $rest])
                <li><b>{{ $lead_in }}</b> {{ $rest }}</li>
            @endforeach
        </ol>
    </section>

    <aside aria-labelledby="ref-title">
        <h2 id="ref-title">Detail untuk dukungan</h2>
        <p class="hint">Sebutkan kode referensi ini kalau Anda menghubungi admin.{{ $hint ?? '' }}</p>
        <dl>
            <dt>Kode referensi</dt><dd id="ref">{{ $ref }}</dd>
            <dt>Waktu</dt><dd id="time">{{ $time }}</dd>
            <dt>Alamat</dt><dd id="path">{{ $path }}</dd>
            <dt>Akun</dt><dd id="acct">{{ $account }}</dd>
        </dl>
        @if ($message !== '')
            <div class="note">
                <p>Pesan error, hanya tampil untuk admin dengan izin Logging.</p>
                <code>{{ $message }}</code>
            </div>
        @endif
        @php try { $contact = trim((string) app(\App\Services\SystemSettings::class)->get('company_email')); } catch (\Throwable) { $contact = ''; } @endphp
        @if ($contact !== '')
            <p class="contact">Kontak admin: <a href="mailto:{{ $contact }}">{{ $contact }}</a></p>
        @endif
    </aside>
</main>

<footer>
    <span>{{ $appName }}</span>
    <a href="{{ route('privacy.policy') }}">Kebijakan privasi</a>
    <a href="{{ route('terms.service') }}">Ketentuan layanan</a>
</footer>

<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    var back = document.querySelector('[data-back]');
    if (back) back.addEventListener('click', function () {
        if (history.length > 1) history.back(); else location.href = back.dataset.back;
    });

    var retry = $('retry');
    if (retry) {
        var left = parseInt(retry.dataset.seconds, 10);
        var tick = function () { retry.textContent = left > 0 ? 'Coba lagi dalam ' + left + ' detik' : 'Coba lagi'; };
        var timer = setInterval(function () {
            left--; tick();
            if (left <= 0) { clearInterval(timer); retry.disabled = false; }
        }, 1000);
        retry.addEventListener('click', function () { location.reload(); });
    }

})();
</script>
</body>
</html>
