@extends('layouts.guest')
@section('title', __('Verify Your Email'))
@section('content')
<main class="ev">
    <section class="ev-panel" aria-labelledby="ev-title">
        <img class="ev-logo" src="{{ asset('images/soundfresh-logo.webp') }}" alt="SoundFresh">
        <span class="ev-icon material-icons-outlined" aria-hidden="true">mark_email_read</span>
        <h1 id="ev-title">{{ __('Verify Your Email') }}</h1>
        {{-- Never claim the mail went out when it did not. --}}
        <p>{{ $sendFailed ? __('The verification email is addressed to:') : __('We sent a verification email to:') }}</p>
        <p class="ev-email"><span class="material-icons-outlined" aria-hidden="true">mail</span><span>{{ $email }}</span></p>
        <p>{!! __('To complete your registration and activate your Soundfresh account, open your inbox and click the :button button.', ['button' => '<strong>'.e(__('Verify Email')).'</strong>']) !!}</p>

        <div class="ev-help">
            <h2><span class="material-icons-outlined" aria-hidden="true">info</span>{{ __("Haven't received the email?") }}</h2>
            <ul>
                @foreach ([__('Check your Spam or Promotions folder.'), __('Make sure the email address is correct.'), __('Wait a few minutes; delivery may take some time.')] as $tip)
                    <li><span class="material-icons-outlined" aria-hidden="true">check_circle</span>{{ $tip }}</li>
                @endforeach
            </ul>
        </div>

        @php($state = session('resent') ? 'success' : ($sendFailed ? 'error' : ''))
        <p id="ev-status" class="ev-status {{ $state }}" role="status" aria-live="polite">@if ($state === 'success'){{ __('The verification email was sent again. Please check your inbox.') }}@elseif ($state === 'error'){{ __('The email could not be sent. Check your internet connection and try again.') }}@endif</p>

        {{-- Works as a plain form without JavaScript. --}}
        <form id="ev-resend" method="POST" action="{{ route('verification.resend') }}"
              data-sending="{{ __('Sending email...') }}"
              data-success="{{ __('The verification email was sent again. Please check your inbox.') }}"
              data-limited="{{ __('You just requested a verification email. Please wait before trying again.') }}"
              data-error="{{ __('The email could not be sent. Check your internet connection and try again.') }}"
              data-countdown="{{ __('Resend again in :seconds seconds') }}">
            @csrf
            <button type="submit" class="ev-button"><span class="material-icons-outlined" aria-hidden="true">refresh</span><span class="ev-label">{{ __('Resend Verification Email') }}</span></button>
        </form>

        <form class="ev-logout" method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"><span class="material-icons-outlined" aria-hidden="true">logout</span>{{ __('Logout') }}</button>
        </form>
    </section>
</main>
@endsection

@push('css')
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap">
<style>
.ev { min-height:100vh; display:grid; place-items:center; padding:72px 16px 32px; background:linear-gradient(rgba(8,8,8,.35),rgba(8,8,8,.62)), url('{{ asset('images/soundfresh-verification-bg.webp') }}') center/cover fixed, #080808; font-family:'Inter',sans-serif; }
.ev-panel { width:100%; max-width:740px; padding:40px 48px; text-align:center; color:#d1d5db; background:rgba(10,10,12,.94); border:1px solid rgba(255,150,41,.75); border-radius:28px; box-shadow:0 30px 80px rgba(0,0,0,.7),0 0 40px rgba(255,150,41,.18); font-size:15px; line-height:1.65; }
.ev-panel p { margin:0 auto 14px; max-width:56ch; }
.ev-logo { width:210px; max-width:70%; height:auto; margin-bottom:22px; }
.ev-icon { display:grid; place-items:center; width:76px; height:76px; margin:0 auto 14px; border-radius:50%; background:rgba(255,150,41,.14); color:#ff9629; font-size:40px; }
.ev h1 { margin:0 0 10px; color:#fff; font:800 clamp(26px,5vw,34px)/1.2 'Plus Jakarta Sans',sans-serif; }
.ev strong { color:#fff; }
.ev .ev-email { display:inline-flex; align-items:center; gap:10px; max-width:100%; margin-bottom:18px; padding:10px 16px; border:1px solid #ff9629; border-radius:22px; background:#24170d; color:#fff; font-weight:600; }
.ev-email span:last-child { min-width:0; overflow-wrap:anywhere; }
.ev-email .material-icons-outlined, .ev-help .material-icons-outlined { color:#ff9629; font-size:20px; flex:0 0 auto; }
.ev-help { margin:6px 0 18px; padding:18px 22px; text-align:left; border:1px solid #2a3242; border-radius:18px; background:#151923; }
.ev-help h2 { display:flex; align-items:center; gap:10px; margin:0 0 10px; color:#fff; font:700 16px 'Plus Jakarta Sans',sans-serif; }
.ev-help h2 .material-icons-outlined { color:#60a5fa; }
.ev-help ul { margin:0; padding:0; list-style:none; }
.ev-help li { display:flex; gap:10px; padding:4px 0; }
.ev-help li .material-icons-outlined { color:#ff9629; margin-top:2px; }
.ev .ev-status:empty { display:none; }
.ev .ev-status { max-width:none; padding:11px 14px; border-radius:12px; border:1px solid rgba(96,165,250,.45); background:rgba(96,165,250,.1); color:#dbeafe; font-weight:500; }
.ev .ev-status.success { border-color:rgba(52,211,153,.5); background:rgba(52,211,153,.12); color:#a7f3d0; }
.ev .ev-status.error { border-color:rgba(248,113,113,.5); background:rgba(248,113,113,.12); color:#fecaca; }
.ev-status.success::before { content:'✓ '; } .ev-status.error::before { content:'! '; font-weight:800; }
.ev button { display:inline-flex; align-items:center; justify-content:center; gap:10px; cursor:pointer; }
.ev-button { width:100%; min-height:52px; padding:10px 18px; border:0; border-radius:14px; background:linear-gradient(110deg,#ed3024 0%,#ed3024 45%,#ff9629 160%); color:#fff; text-shadow:0 1px 3px rgba(0,0,0,.45); font:700 16px 'Plus Jakarta Sans',sans-serif; transition:filter .2s,transform .1s; }
.ev-button:hover:not(:disabled) { filter:brightness(1.08); } .ev-button:active:not(:disabled) { transform:translateY(1px); }
.ev-button:disabled { opacity:.55; cursor:not-allowed; }
.ev-button.busy .material-icons-outlined { animation:ev-spin 1s linear infinite; }
@keyframes ev-spin { to { transform:rotate(360deg); } }
.ev-logout { margin-top:18px; padding-top:14px; border-top:1px solid rgba(255,255,255,.12); }
.ev-logout button { min-height:44px; padding:0 18px; border:0; border-radius:10px; background:none; color:#ff9629; font-weight:600; }
.ev button:focus-visible { outline:2px solid #ff9629; outline-offset:2px; }
@media (max-width:767px) { .ev { align-items:start; } .ev-panel { padding:26px 18px; border-radius:22px; font-size:14px; } .ev-logo { width:170px; } .ev-icon { width:60px; height:60px; font-size:32px; } }
@media (min-width:768px) and (max-height:900px) { .ev { padding:28px 16px; } .ev-panel { padding:20px 40px; font-size:14px; line-height:1.55; } .ev-panel p { margin-bottom:9px; } .ev-logo { width:170px; margin-bottom:8px; } .ev-icon { width:50px; height:50px; margin-bottom:8px; font-size:28px; } .ev h1 { font-size:28px; margin-bottom:4px; } .ev .ev-email { margin-bottom:10px; padding:7px 18px; } .ev-help { margin:2px 0 12px; padding:12px 18px; } .ev-help h2 { margin-bottom:4px; } .ev-help li { padding:1px 0; } .ev-button { min-height:46px; } .ev-logout { margin-top:10px; padding-top:6px; } }
@media (prefers-reduced-motion:reduce) { .ev-button, .ev-button .material-icons-outlined { transition:none; animation:none !important; } }
</style>
@endpush

@push('script')
<script>
(() => {
    const form = document.getElementById('ev-resend'), status = document.getElementById('ev-status');
    const button = form.querySelector('button'), label = form.querySelector('.ev-label'), idle = label.textContent;
    const text = form.dataset;
    const show = (state, message) => { status.className = `ev-status ${state}`; status.textContent = message; };
    const ready = () => { button.disabled = false; button.classList.remove('busy'); label.textContent = idle; };
    // The wait time comes from the server (Retry-After); none is assumed.
    const countdown = seconds => {
        const until = Date.now() + seconds * 1000;
        const tick = () => {
            const left = Math.ceil((until - Date.now()) / 1000);
            if (left <= 0) return ready();
            label.textContent = text.countdown.replace(':seconds', left);
            setTimeout(tick, 1000);
        };
        button.classList.remove('busy'); tick();
    };
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        button.disabled = true; button.classList.add('busy'); label.textContent = text.sending;
        show('', text.sending);
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            // 204: already verified. 401/419: session gone. A reload follows the normal redirects.
            if ([204, 401, 419].includes(response.status)) return location.reload();
            if (response.status === 429) {
                show('error', text.limited);
                const wait = Number(response.headers.get('Retry-After'));
                return wait > 0 ? countdown(wait) : ready();
            }
            show(response.status === 202 ? 'success' : 'error', response.status === 202 ? text.success : text.error);
        } catch { show('error', text.error); }
        ready();
    });
})();
</script>
@endpush
