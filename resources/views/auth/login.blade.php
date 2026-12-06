@php($bodyClass = 'soundfresh-login')
@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
<main class="lg-page">
    <section class="lg-hero" aria-label="{{ __('Tentang Soundfresh') }}">
        <a class="lg-hero-brand" href="{{ url('/') }}"><img src="{{ URL::asset('images/soundfresh-logo.webp') }}" alt="Soundfresh"></a>
        <p class="lg-title">{{ __('Distribusi Musik') }} <span>{{ __('Tanpa Batas') }}</span></p>
        <p class="lg-lead">{{ __('Platform aggregator dan publishing musik untuk musisi, label, dan kreator Indonesia.') }}</p>
        <ul class="lg-platforms" aria-label="{{ __('Platform distribusi') }}">
            <li><i class="bx bxl-spotify lg-spotify" aria-hidden="true"></i>Spotify</li><li><i class="bx bxl-apple" aria-hidden="true"></i>Apple Music</li><li><i class="bx bxl-youtube lg-youtube" aria-hidden="true"></i>YouTube Music</li><li><i class="bx bxl-tiktok" aria-hidden="true"></i>TikTok</li><li class="lg-more">{{ __('100+ platform lainnya') }}</li>
        </ul>
        <ul class="lg-features">
            <li><span class="material-icons-outlined" aria-hidden="true">rocket_launch</span><strong>{{ __('Distribusi Global') }}</strong>{{ __('Ke 100+ platform') }}</li>
            <li><span class="material-icons-outlined" aria-hidden="true">paid</span><strong>{{ __('Royalti Transparan') }}</strong>{{ __('Monitoring dan laporan royalti') }}</li>
            <li><span class="material-icons-outlined" aria-hidden="true">insert_chart</span><strong>Publishing &amp; Manajemen Katalog</strong>{{ __('Pengelolaan katalog musik') }}</li>
        </ul>
    </section>

    <section class="lg-panel" aria-labelledby="login-title">
        <div class="lg-card">
            <a class="lg-brand" href="{{ url('/') }}"><img src="{{ URL::asset('build/images/logo-soundfresh-vertical.png') }}" alt="Soundfresh"></a>
            <h1 id="login-title" class="visually-hidden">{{ __('Masuk') }}</h1>
            <p class="lg-sub">{{ __('Kelola katalog, distribusi, publishing, dan royalti.') }}</p>

            <form method="POST" action="{{ route('login') }}" id="login-form">
                @csrf
                <div class="lg-field">
                    <label class="visually-hidden" for="email">Email</label>
                    <div class="lg-input @error('email') lg-invalid @enderror">
                        <span class="material-icons-outlined" aria-hidden="true">mail</span>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" placeholder="Email" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    </div>
                    @error('email')<small class="lg-error" id="email-error" role="alert">{{ $message }}</small>@enderror
                </div>
                <div class="lg-field">
                    <label class="visually-hidden" for="password">{{ __('Password') }}</label>
                    <div class="lg-input @error('password') lg-invalid @enderror">
                        <span class="material-icons-outlined" aria-hidden="true">lock</span>
                        <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="{{ __('Password') }}" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                        <button type="button" id="toggle-password" aria-label="{{ __('Tampilkan kata sandi') }}" aria-pressed="false"><span class="material-icons-outlined" aria-hidden="true">visibility_off</span></button>
                    </div>
                    @error('password')<small class="lg-error" id="password-error" role="alert">{{ $message }}</small>@enderror
                </div>
                <div class="lg-options">
                    <label><input type="checkbox" role="switch" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}><span>{{ __('Ingat saya') }}</span></label>
                    @if (Route::has('password.request'))<a href="{{ route('password.request') }}" data-forgot>{{ __('Lupa password?') }}</a>@endif
                </div>
                <button type="submit" class="lg-submit" id="login-submit">
                    <span class="lg-spinner" aria-hidden="true"></span>
                    <span class="lg-submit-text">{{ __('Masuk') }}</span>
                    <span class="material-icons-outlined lg-arrow" aria-hidden="true">arrow_forward</span>
                </button>
            </form>

            {{-- No Google button: the application has no OAuth login to connect it to. --}}
            <p class="lg-signup">{{ __('Baru di Soundfresh?') }} <a href="{{ route('register') }}">{{ __('Buat akun') }}</a></p>
            <p class="lg-copy">© {{ date('Y') }} Soundfresh Aggregator. All rights reserved.</p>
        </div>
    </section>

    {{-- One modal for server errors (wrong credentials) and for fields the browser rejects. --}}
    @php($loginError = $errors->first())
    @php($isMismatch = $loginError === 'The provided credentials do not match our records.')
    <dialog class="lg-modal" id="login-modal" aria-labelledby="login-modal-title" aria-describedby="login-modal-text" @if($errors->any()) data-open @endif>
        <span class="material-icons-outlined lg-modal-icon" aria-hidden="true">error_outline</span>
        <h2 id="login-modal-title">{{ $isMismatch ? 'Login gagal' : 'Data belum sesuai' }}</h2>
        <p id="login-modal-text">{{ $isMismatch ? 'Email atau password yang Anda masukkan tidak cocok.' : $loginError }}</p>
        <ul>
            <li>{{ __('Periksa ejaan alamat email.') }}</li>
            <li>{{ __('Pastikan Caps Lock tidak aktif saat mengetik password.') }}</li>
            <li>{{ __('Gunakan "Lupa password?" jika Anda tidak ingat password.') }}</li>
        </ul>
        <div class="lg-modal-actions">
            <form method="dialog"><button class="lg-modal-primary">{{ __('Coba lagi') }}</button></form>
            @if (Route::has('password.request'))<a href="{{ route('password.request') }}" data-forgot>{{ __('Lupa password?') }}</a>@endif
        </div>
    </dialog>

    {{-- Forgot password without leaving the page; posts to the existing password.email route. --}}
    @if (Route::has('password.email'))
    <dialog class="lg-modal" id="forgot-modal" aria-labelledby="forgot-title" @if (session('forgot')) data-open @endif>
        <button type="button" class="lg-modal-close" data-close aria-label="{{ __('Tutup') }}"><span class="material-icons-outlined" aria-hidden="true">close</span></button>
        <span class="material-icons-outlined lg-modal-icon lg-modal-icon-brand" aria-hidden="true">lock_reset</span>
        <h2 id="forgot-title">{{ __('Lupa password?') }}</h2>
        <p>{{ __('Masukkan email akun Anda. Kami akan mengirim tautan untuk membuat password baru.') }}</p>
        <form method="POST" action="{{ route('password.email') }}" id="forgot-form" novalidate>
            @csrf
            <label class="visually-hidden" for="forgot-email">Email</label>
            <div class="lg-input">
                <span class="material-icons-outlined" aria-hidden="true">mail</span>
                <input id="forgot-email" name="email" type="email" required autocomplete="email" placeholder="Email">
            </div>
            <p class="lg-forgot-message" id="forgot-message" role="status" aria-live="polite"></p>
            <button type="submit" class="lg-modal-primary" id="forgot-submit">{{ __('Kirim tautan reset') }}</button>
        </form>
    </dialog>
    @endif
</main>
@endsection

@push('css')
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800;1,800&display=swap" rel="stylesheet">
<style>
:root { --font-heading:'Plus Jakarta Sans','Noto Sans',sans-serif; --font-body:Inter,'Noto Sans',sans-serif;
    --lg-orange:#ff9629; --lg-text:#171717; --lg-muted:#6b7280; --lg-border:#e5e7eb; --lg-dark:#090909;
    --lg-gradient:linear-gradient(110deg,#ed3024 0%,#ed3024 45%,#ff9629 160%); }
body.soundfresh-login { margin:0; background:#f5f7fa; font-family:var(--font-body); overflow-x:hidden; }
.lg-page, .lg-page * { box-sizing:border-box; }

/* Phone: only the login form over the full-screen photo; the promo panel appears from tablet up. */
.lg-page { display:flex; flex-direction:column; min-height:100vh; min-height:100dvh; background:linear-gradient(rgba(9,9,9,.45),rgba(9,9,9,.6)), url('{{ URL::asset('build/images/auth/login-headphone.webp') }}') 43% center/cover no-repeat, var(--lg-dark); }
.lg-hero { display:none; color:#fff; }
.lg-hero ul { margin:0; padding:0; list-style:none; }
.lg-hero-brand img { display:block; width:220px; height:auto; }
.lg-title { margin:20px 0 0; font-family:var(--font-heading); font-size:32px; line-height:1.1; font-weight:800; color:#fff; }
.lg-title span { display:block; color:var(--lg-orange); }
.lg-title span::after { content:""; display:block; width:2.9em; height:.32em; margin:.02em 0 0 3.15em; background:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 200 22' preserveAspectRatio='none'%3E%3Cpath d='M2 20C48 6 122 0 198 7C126 6 62 11 2 20Z' fill='%23ff7900' stroke='%23ff7900' stroke-width='2' stroke-linejoin='round'/%3E%3C/svg%3E") center/100% 100% no-repeat; }
.lg-lead { max-width:440px; margin:14px 0 0; font-size:16px; line-height:1.55; color:rgba(255,255,255,.9); }
.lg-hero .lg-platforms { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin-top:16px; }
.lg-platforms li { display:flex; align-items:center; gap:7px; padding:8px 14px; border:1px solid rgba(255,255,255,.28); border-radius:999px; background:rgba(0,0,0,.65); font-size:13px; font-weight:600; }
.lg-platforms i { font-size:1.55em; line-height:1; }
.lg-spotify { color:#1ed760; }
.lg-youtube { color:#ff0033; }
.lg-platforms .lg-more { border:0; background:none; padding-inline:2px; }
.lg-hero .lg-features { display:none; }

.lg-panel { flex:1; display:flex; align-items:center; justify-content:center; padding:72px 16px 24px; }
.lg-card { position:relative; width:100%; max-width:480px; padding:28px 20px; border-radius:28px; background:#fff; color:var(--lg-text); text-align:center; box-shadow:0 18px 50px rgba(23,23,23,.12); animation:lg-rise .45s ease-out both; }
.lg-brand { display:block; color:var(--lg-text); text-decoration:none; }
.lg-brand img { display:block; width:104px; height:104px; margin:0 auto; object-fit:contain; }
.lg-sub { margin:14px 0 22px; font-size:15px; color:var(--lg-muted); }
.lg-card form { text-align:left; }
.lg-field { margin-bottom:16px; }
.lg-input { display:flex; align-items:center; gap:12px; height:56px; padding:0 18px; border:1.5px solid var(--lg-border); border-radius:15px; background:#fff; transition:border-color .18s, box-shadow .18s; }
.lg-input:focus-within { border-color:var(--lg-orange); box-shadow:0 0 0 3px rgba(255,150,41,.2); }
.lg-invalid { border-color:#dc2626; }
.lg-input > span { font-size:22px; color:var(--lg-muted); }
.soundfresh-login .lg-input input { flex:1; min-width:0; width:auto; height:100%; margin:0; padding:0; border:0; outline:0; background:transparent; color:var(--lg-text); font-family:var(--font-body); font-size:16px; -webkit-text-fill-color:var(--lg-text); text-align:left !important; text-indent:0 !important; direction:ltr; }
.soundfresh-login .lg-input input#email::placeholder, .soundfresh-login .lg-input input#password::placeholder { color:var(--lg-muted) !important; -webkit-text-fill-color:var(--lg-muted); opacity:1!important; text-align:left !important; }
.soundfresh-login .lg-input input#email, .soundfresh-login .lg-input input#password { border:0 !important; box-shadow:none !important; }
.soundfresh-login .lg-input input#email:-webkit-autofill, .soundfresh-login .lg-input input#password:-webkit-autofill { box-shadow:0 0 0 1000px #fff inset !important; }
.lg-input button { display:grid; place-items:center; width:44px; height:44px; margin-right:-10px; padding:0; border:0; background:transparent; color:var(--lg-muted); cursor:pointer; }
.lg-error { display:block; margin-top:6px; font-size:13px; color:#b91c1c; animation:lg-fade .3s ease-out both; }
.lg-options { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px; margin:0 0 18px; font-size:14px; font-weight:500; }
.lg-options label { display:flex; align-items:center; gap:10px; min-height:44px; margin:0; cursor:pointer; }
.lg-options input { appearance:none; position:relative; flex:0 0 44px; width:44px; height:24px; margin:0; border:0; border-radius:99px; background:#cbd5e1; cursor:pointer; transition:background-color .2s; }
.lg-options input::after { content:''; position:absolute; top:3px; left:3px; width:18px; height:18px; border-radius:50%; background:#fff; box-shadow:0 1px 4px rgba(0,0,0,.3); transition:transform .2s ease; }
.lg-options input:checked { background:var(--lg-orange); }
.lg-options input:checked::after { transform:translateX(20px); }
@media (prefers-reduced-motion:reduce) { .lg-options input, .lg-options input::after { transition:none; } }
.lg-card a:not(.lg-brand) { color:#d62a1f; font-weight:600; text-decoration:none; }
/* Official brand gradient; the red end sits behind the label so white stays readable. */
.lg-submit { display:flex; align-items:center; justify-content:center; gap:10px; width:100%; height:62px; border:0; border-radius:16px; background:var(--lg-gradient); color:#fff; font-family:var(--font-heading); font-size:19px; font-weight:700; cursor:pointer; box-shadow:0 10px 22px rgba(255,75,31,.24); transition:filter .18s, transform .12s; }
.lg-submit:hover { filter:brightness(1.07); }
.lg-submit:active { transform:translateY(2px) scale(.995); }
.lg-submit:disabled { opacity:.75; cursor:wait; }
.lg-spinner { display:none; width:20px; height:20px; border:3px solid rgba(255,255,255,.45); border-top-color:#fff; border-radius:50%; animation:lg-spin .7s linear infinite; }
.lg-submit.is-loading .lg-spinner { display:inline-block; }
.lg-submit.is-loading .lg-arrow { display:none; }
.lg-card :focus-visible { outline:3px solid var(--lg-orange); outline-offset:2px; }
.lg-input input:focus-visible { outline:0; }
.lg-signup { margin:22px 0 0; font-size:14px; color:var(--lg-muted); }
.lg-copy { margin:22px 0 0; font-size:13px; color:var(--lg-muted); }

.lg-modal { width:min(420px, calc(100vw - 32px)); padding:28px 24px 22px; border:0; border-radius:22px; background:#fff; color:var(--lg-text); font-family:var(--font-body); text-align:center; box-shadow:0 30px 70px rgba(9,9,9,.35); }
.lg-modal::backdrop { background:rgba(9,9,9,.62); }
.lg-modal[open] { animation:lg-rise .25s ease-out both; }
.lg-modal-icon { display:inline-grid; place-items:center; width:64px; height:64px; border-radius:50%; background:#fee2e2; color:#b91c1c; font-size:34px; }
.lg-modal h2 { margin:14px 0 6px; font-family:var(--font-heading); font-size:22px; font-weight:800; color:var(--lg-text); }
.lg-modal p { margin:0 0 12px; font-size:15px; line-height:1.55; }
.lg-modal ul { margin:0 0 20px; padding:12px 14px 12px 30px; border-radius:12px; background:#fff4ea; text-align:left; font-size:13px; line-height:1.7; color:#4b5563; }
.lg-modal-actions { display:flex; flex-direction:column; align-items:center; gap:12px; }
.lg-modal-actions form { width:100%; }
.lg-modal-primary { width:100%; min-height:48px; border:0; border-radius:14px; background:var(--lg-gradient); color:#fff; font-family:var(--font-heading); font-size:16px; font-weight:700; cursor:pointer; }
.lg-modal a { color:#d62a1f; font-weight:600; font-size:14px; text-decoration:none; }
.lg-modal :focus-visible { outline:3px solid var(--lg-orange); outline-offset:2px; }
@media (prefers-reduced-motion:reduce) { .lg-modal[open] { animation:none; } }

.lg-modal-close { position:absolute; top:10px; right:10px; display:grid; place-items:center; width:44px; height:44px; border:0; border-radius:12px; background:transparent; color:#4b5563; cursor:pointer; }
.lg-modal-icon-brand { background:#fff1e3; color:#d62a1f; }
.soundfresh-login .lg-input input#forgot-email { border:0 !important; box-shadow:none !important; }
.soundfresh-login .lg-input input#forgot-email::placeholder { color:var(--lg-muted) !important; -webkit-text-fill-color:var(--lg-muted); opacity:1!important; }
.lg-modal .lg-input { text-align:left; height:54px; }
.lg-modal .lg-forgot-message { min-height:20px; margin:8px 0 10px; font-size:13px; line-height:1.5; text-align:left; }
.lg-forgot-message.is-error { color:#b91c1c; }
.lg-forgot-message.is-ok { color:#166534; }
.lg-modal-primary:disabled { opacity:.7; cursor:wait; }

@keyframes lg-rise { from { opacity:0; transform:translateY(14px); } to { opacity:1; transform:none; } }
@keyframes lg-fade { from { opacity:0; transform:translateY(-4px); } to { opacity:1; transform:none; } }
@keyframes lg-spin { to { transform:rotate(360deg); } }
@media (prefers-reduced-motion:reduce) { .lg-card, .lg-error { animation:none; } .lg-submit { transition:none; } }

/* Tablet: two columns while there is room. */
@media (min-width:768px) and (max-width:1199px) {
    .lg-page { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); background:url('{{ URL::asset('images/soundfresh-login-bg.webp') }}') 38% center/cover, #f5f7fa; }
    .lg-hero { display:flex; flex-direction:column; justify-content:flex-end; padding:32px 24px; background:linear-gradient(transparent 20%,rgba(9,9,9,.85) 62%); }
    .lg-hero-brand img { width:200px; }
    .lg-title { font-size:30px; }
    .lg-lead { font-size:14px; }
    .lg-panel { margin:0; padding:72px 20px 24px; }
}

/* Desktop: laid out on the 1672x941 reference; --u is one reference pixel. */
@media (min-width:1200px) {
    .lg-page { --u:min(100vw / 1672, 100vh / 941); display:block; position:relative; min-height:max(100vh, 600px); overflow:hidden; background:url('{{ URL::asset('images/soundfresh-login-bg.webp') }}') center/cover no-repeat, #f5f7fa; }
    .lg-hero { display:block; position:absolute; left:0; top:50%; width:calc(var(--u) * 860); height:calc(var(--u) * 941); padding:0; background:none; transform:translateY(-50%); }
    .lg-hero > * { position:absolute; left:calc(var(--u) * 93); margin:0; }
    .lg-hero-brand { top:calc(var(--u) * 96); left:calc(var(--u) * 100); }
    .lg-hero-brand img { width:calc(var(--u) * 450); }
    .lg-title { top:calc(var(--u) * 244); font-size:calc(var(--u) * 56); font-style:italic; white-space:nowrap; }
    .lg-lead { top:calc(var(--u) * 424); width:calc(var(--u) * 440); font-size:max(14px, calc(var(--u) * 18)); }
    .lg-hero .lg-platforms { top:calc(var(--u) * 518); flex-wrap:nowrap; gap:calc(var(--u) * 7); margin:0; white-space:nowrap; }
    .lg-platforms li { height:calc(var(--u) * 52); gap:calc(var(--u) * 6); padding:0 calc(var(--u) * 12); font-size:max(12px, calc(var(--u) * 16)); }
    .lg-platforms .lg-more { width:calc(var(--u) * 135); padding:0 calc(var(--u) * 4); white-space:normal; line-height:1.25; font-size:max(12px, calc(var(--u) * 16)); }
    .lg-hero .lg-features { top:calc(var(--u) * 742); display:grid; grid-template-columns:repeat(3,calc(var(--u) * 245)); font-size:max(12px, calc(var(--u) * 18)); line-height:1.35; }
    .lg-features li { padding:0 calc(var(--u) * 14) 0 calc(var(--u) * 36); border-left:1px solid rgba(255,255,255,.28); }
    .lg-features li:first-child { padding-left:calc(var(--u) * 12); border-left:0; }
    .lg-features .material-icons-outlined { display:block; margin-bottom:calc(var(--u) * 12); font-size:calc(var(--u) * 46); color:var(--lg-orange); }
    .lg-features strong { display:block; }

    .lg-panel { position:absolute; left:calc(50% + var(--u) * 137); top:50%; width:calc(var(--u) * 590); margin:0; padding:0; transform:translateY(-50%); }
    .lg-card { display:flex; flex-direction:column; justify-content:center; max-width:none; min-height:calc(var(--u) * 784); padding:calc(var(--u) * 30) calc(var(--u) * 48) calc(var(--u) * 34); }
    .lg-brand img { width:calc(var(--u) * 170); height:calc(var(--u) * 170); }
    .lg-sub { margin:calc(var(--u) * 18) 0 calc(var(--u) * 30); font-size:max(13px, calc(var(--u) * 16)); }
    .lg-field { margin-bottom:calc(var(--u) * 18); }
    .lg-input { height:max(44px, calc(var(--u) * 57)); }
    .soundfresh-login .lg-input input { font-size:max(14px, calc(var(--u) * 17)); }
    .lg-options { margin-bottom:calc(var(--u) * 26); font-size:max(13px, calc(var(--u) * 16)); }
    .lg-submit { height:max(46px, calc(var(--u) * 62)); font-size:max(16px, calc(var(--u) * 22)); }
    .lg-signup { margin-top:calc(var(--u) * 34); font-size:max(13px, calc(var(--u) * 16)); }
    .lg-copy { margin-top:calc(var(--u) * 40); font-size:max(12px, calc(var(--u) * 14)); }
}
</style>
@endpush

@push('script')
<script>
// Coming through the login page starts a new registration.
try { sessionStorage.removeItem('sf-register-draft'); } catch (e) {}
(function () {
    const toggle = document.getElementById('toggle-password');
    const password = document.getElementById('password');
    const submit = document.getElementById('login-submit');

    toggle.addEventListener('click', function () {
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', show);
        toggle.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        toggle.querySelector('span').textContent = show ? 'visibility' : 'visibility_off';
    });

    const modal = document.getElementById('login-modal');
    const email = document.getElementById('email');

    function showModal(title, text) {
        if (title) {
            document.getElementById('login-modal-title').textContent = title;
            document.getElementById('login-modal-text').textContent = text;
        }
        if (!modal.open) modal.showModal();
    }
    // Empty or malformed fields: replace the browser bubble with the modal.
    document.getElementById('login-form').addEventListener('invalid', function (event) {
        event.preventDefault();
        const field = event.target;
        if (modal.open) return;
        const text = field === email
            ? (field.validity.valueMissing ? 'Alamat email belum diisi.' : 'Format email belum benar, contoh: nama@email.com.')
            : 'Password belum diisi.';
        showModal('Data belum sesuai', text);
        modal.returnField = field;
    }, true);
    modal.addEventListener('close', function () {
        if (document.getElementById('forgot-modal')?.open) return;
        (modal.returnField || password).focus();
        modal.returnField = null;
    });
    if (modal.hasAttribute('data-open')) showModal();

    const forgot = document.getElementById('forgot-modal');
    if (forgot) {
        const form = document.getElementById('forgot-form');
        const field = document.getElementById('forgot-email');
        const message = document.getElementById('forgot-message');
        const send = document.getElementById('forgot-submit');
        const say = (text, state) => { message.textContent = text; message.className = 'lg-forgot-message' + (state ? ' is-' + state : ''); };

        document.querySelectorAll('[data-forgot]').forEach(link => link.addEventListener('click', event => {
            event.preventDefault();
            if (modal.open) { modal.returnField = null; modal.close(); }
            field.value = email.value;
            say('');
            forgot.showModal();
            field.focus();
        }));
        forgot.querySelector('[data-close]').addEventListener('click', () => forgot.close());
        if (forgot.hasAttribute('data-open')) { forgot.showModal(); field.focus(); }

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!field.checkValidity()) {
                say(field.validity.valueMissing ? 'Alamat email belum diisi.' : 'Format email belum benar, contoh: nama@email.com.', 'error');
                field.focus();
                return;
            }
            send.disabled = true;
            send.textContent = 'Mengirim…';
            say('');
            try {
                const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                // 200 and 422 (unknown address or sent too recently) get one answer, so the page does not reveal which emails have accounts.
                if (response.ok || response.status === 422) {
                    say('Jika email tersebut terdaftar, tautan reset sudah dikirim. Periksa kotak masuk dan spam. Bila belum ada, tunggu beberapa menit sebelum mengirim ulang.', 'ok');
                } else if (response.status === 419) {
                    say('Sesi halaman sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.', 'error');
                } else {
                    say('Tautan belum bisa dikirim. Coba lagi beberapa saat.', 'error');
                }
            } catch (error) {
                say('Tidak ada koneksi ke server. Periksa jaringan lalu coba lagi.', 'error');
            }
            send.disabled = false;
            send.textContent = 'Kirim tautan reset';
        });
    }

    function loading(on) {
        submit.disabled = on;
        submit.classList.toggle('is-loading', on);
        submit.querySelector('.lg-submit-text').textContent = on ? 'Memproses…' : 'Masuk';
    }

    // The submit event only fires after native validation passes; the normal POST continues.
    document.getElementById('login-form').addEventListener('submit', () => loading(true));
    // Restore the button when the page comes back from the browser's back/forward cache.
    window.addEventListener('pageshow', () => loading(false));
})();
</script>
@endpush
