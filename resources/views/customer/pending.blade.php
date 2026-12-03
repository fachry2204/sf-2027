@extends('layouts.guest')
@php
    $profile = current_user()->profile;
    $status = $profile->status;
    $accent = fn (string $sentence, string $word) => __($sentence, ['word' => '<span class="ap-accent">'.e(__($word)).'</span>']);
    [$title, $lead, $badge] = match ($status) {
        'blocked' => [$accent('Account :word', 'Blocked'), __('Your account has been blocked.'), 'Blocked'],
        'needs_revision' => [$accent('Your Data Needs :word', 'Revision'), __('Thank you for registering with Soundfresh.'), 'Needs Revision'],
        default => [$accent('Account Under :word', 'Verification'), __('Thank you for registering with Soundfresh.'), 'Pending'],
    };
    // Only promise a channel this installation can actually send on.
    $whatsapp = config('services.whatsapp.url') && $profile->phone;
    $website = config('app.website_url');
@endphp
@section('title', __('Account Status'))
@section('content')
<main class="ap">
    <section class="ap-panel" aria-labelledby="ap-title">
        <img class="ap-logo" src="{{ asset('images/soundfresh-logo.webp') }}" alt="SoundFresh">

        <svg class="ap-art" viewBox="0 0 200 130" aria-hidden="true" focusable="false">
            <rect x="52" y="16" width="86" height="108" rx="10" fill="#f4f4f5"/>
            <rect x="73" y="7" width="44" height="18" rx="6" fill="#ff9629"/>
            <circle cx="73" cy="48" r="8" fill="#9ca3af"/><path d="M60 69c0-18 26-18 26 0z" fill="#9ca3af"/>
            <path d="M92 44h32M92 55h32M92 66h22M64 84h60M64 96h46M64 108h52" stroke="#9ca3af" stroke-width="5" stroke-linecap="round"/>
            <path d="M20 66h34M20 116h34M25 66c0 20 12 17 12 25s-12 5-12 25M49 66c0 20-12 17-12 25s12 5 12 25" fill="none" stroke="#ff9629" stroke-width="5" stroke-linecap="round"/>
            <circle cx="140" cy="68" r="27" fill="#1c1c1f" stroke="#ff9629" stroke-width="8"/>
            <path d="M128 68l9 9 16-18" fill="none" stroke="#ff9629" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M160 89l22 23" stroke="#ff9629" stroke-width="11" stroke-linecap="round"/>
        </svg>

        <h1 id="ap-title">{!! $title !!}</h1>
        <p class="ap-lead">{{ $lead }}</p>
        @if ($status === 'pending')
            <p class="ap-lead">{{ __('Our team is verifying your data. We will let you know once it is done.') }}</p>
        @endif

        @if (session('success'))
            <p class="ap-flash" role="status">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <p class="ap-flash error" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($status === 'pending')
            <ol class="ap-steps" aria-label="{{ __('Verification progress') }}">
                <li class="done"><span class="material-icons-outlined" aria-hidden="true">check</span>{{ __('Registration Complete') }}<small class="visually-hidden">{{ __('Completed') }}</small></li>
                <li class="now" aria-current="step"><span class="material-icons-outlined" aria-hidden="true">hourglass_empty</span>{{ __('Data Verification') }}</li>
                <li><span class="material-icons-outlined" aria-hidden="true">rocket_launch</span>{{ __('Account Active') }}</li>
            </ol>
        @endif

        @if ($status !== 'needs_revision' && $profile->reason)
            <div class="ap-box ap-reason"><strong>{{ __('Reason') }}</strong><p>{{ $profile->reason }}</p></div>
        @endif

        @if ($status === 'needs_revision')
            <div class="ap-box ap-revision">
                <h2>{{ __('Your registration needs these updates before we can verify you:') }}</h2>
                <ul>
                    @foreach ($profile->revision_items ?? [] as $item)
                        <li>{{ __(config('profile-revision.items')[$item] ?? $item) }}</li>
                    @endforeach
                </ul>
                @if ($profile->reason)
                    <p>{{ $profile->reason }}</p>
                @endif
                <div class="ap-actions">
                    <a href="{{ route('profile') }}" class="ap-secondary">{{ __('Update Profile') }}</a>
                    <button type="button" class="ap-secondary" data-bs-toggle="modal" data-bs-target="#resubmit-modal">{{ __('Submit for Re-review') }}</button>
                </div>
            </div>
        @endif

        <div class="ap-box ap-channels">
            <p><span class="material-icons-outlined" aria-hidden="true">mail</span><span>{!! __('You will be notified by :channel.', ['channel' => '<b>Email</b>']) !!}</span></p>
            @if ($whatsapp)
                <p><span class="material-icons-outlined" aria-hidden="true">chat</span><span>{!! __('We will also send updates by :channel.', ['channel' => '<b>WhatsApp</b>']) !!}</span></p>
            @endif
        </div>

        <p class="ap-badge {{ $status }}"><span class="material-icons-outlined" aria-hidden="true">schedule</span>{{ __('Account Status') }}: <strong>{{ __($badge) }}</strong></p>
        <p>{{ __('Thank you for trusting Soundfresh!') }}</p>

        @if ($website)
            <a class="ap-button" href="{{ $website }}"><span class="material-icons-outlined" aria-hidden="true">home</span>{{ __('Back to Website') }}</a>
        @endif
        <form class="ap-logout" method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">{{ __('Logout') }}</button>
        </form>
    </section>
</main>
@endsection

@if ($status === 'needs_revision')
@push('modals')
<div class="modal fade" id="resubmit-modal" tabindex="-1" aria-labelledby="resubmit-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="resubmit-title">{{ __('Submit for Re-review') }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body">{{ __('Are you sure you want to submit your updated profile for re-review? Our team will re-verify your data.') }}</div>
            <form class="modal-footer" action="{{ route('profile.resubmit') }}" method="POST">
                @csrf
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('Submit') }}</button>
            </form>
        </div>
    </div>
</div>
@endpush
@endif

@push('css')
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap">
<style>
.ap { min-height:100vh; display:grid; place-items:center; padding:72px 16px 32px; background:linear-gradient(rgba(8,8,8,.12),rgba(8,8,8,.28)), url('{{ asset('images/soundfresh-account-pending-bg.webp') }}') center/cover fixed, #080808; font-family:'Inter',sans-serif; }
.ap-panel { width:100%; max-width:1000px; padding:36px 56px; text-align:center; color:#d1d5db; background:rgba(10,10,12,.94); border:1px solid rgba(255,150,41,.72); border-radius:28px; box-shadow:0 30px 80px rgba(0,0,0,.7),0 0 44px rgba(255,150,41,.2); font-size:15px; line-height:1.6; animation:ap-in .4s ease-out; }
@keyframes ap-in { from { opacity:0; } }
.ap-panel p { margin:0 0 8px; }
.ap-logo { width:210px; max-width:70%; height:auto; }
.ap-art { display:block; width:170px; height:auto; margin:10px auto 4px; }
.ap h1 { margin:0 0 8px; color:#fff; font:800 clamp(26px,4vw,40px)/1.2 'Plus Jakarta Sans',sans-serif; text-wrap:balance; }
.ap-accent { color:#ff9629; }
.ap-panel .ap-lead { margin:0 auto; max-width:60ch; font-size:16px; }
.ap-panel .ap-flash { margin:12px auto 0; padding:10px 14px; max-width:620px; border-radius:12px; border:1px solid rgba(52,211,153,.5); background:rgba(52,211,153,.12); color:#a7f3d0; }
.ap-panel .ap-flash.error { border-color:rgba(248,113,113,.5); background:rgba(248,113,113,.12); color:#fecaca; }
.ap-steps { display:grid; grid-template-columns:repeat(3,1fr); max-width:620px; margin:22px auto 4px; padding:0; list-style:none; }
.ap-steps li { position:relative; display:flex; flex-direction:column; align-items:center; gap:8px; color:#9ca3af; font:600 13px/1.35 'Plus Jakarta Sans',sans-serif; }
.ap-steps li:not(:first-child)::before { content:''; position:absolute; top:26px; right:calc(50% + 38px); width:calc(100% - 76px); height:2px; background:#4b5563; }
.ap-steps li.now::before { background:#ff9629; }
.ap-steps li .material-icons-outlined { display:grid; place-items:center; width:54px; height:54px; border:2px solid #4b5563; border-radius:50%; font-size:26px; }
.ap-steps li.done, .ap-steps li.now { color:#fff; }
.ap-steps li.done .material-icons-outlined, .ap-steps li.now .material-icons-outlined { border-color:#ff9629; color:#fff; }
.ap-steps li.now .material-icons-outlined { background:rgba(255,150,41,.18); box-shadow:0 0 22px rgba(255,150,41,.55); }
.ap-box { max-width:800px; margin:18px auto; padding:14px 20px; border:1px solid rgba(255,255,255,.12); border-radius:16px; background:#15171c; }
.ap-channels { display:flex; justify-content:center; gap:24px; }
.ap-channels p { display:flex; flex:1; align-items:center; justify-content:center; gap:14px; margin:0 !important; text-align:left; }
.ap-channels p + p { border-left:1px solid rgba(255,255,255,.14); padding-left:24px; }
.ap-channels .material-icons-outlined { color:#ff9629; font-size:32px; }
.ap b { color:#ff9629; }
.ap-reason strong { color:#fff; } .ap-reason p { margin:0; color:#fecaca; overflow-wrap:anywhere; }
.ap-revision { text-align:left; border-color:rgba(96,165,250,.5); }
.ap-revision h2 { color:#fff; font:700 16px/1.4 'Plus Jakarta Sans',sans-serif; }
.ap-actions { display:flex; flex-wrap:wrap; justify-content:center; gap:10px; margin-top:12px; }
.ap-secondary { display:inline-flex; align-items:center; min-height:44px; padding:0 18px; border:1px solid #60a5fa; border-radius:12px; background:none; color:#dbeafe; font-weight:600; text-decoration:none; }
.ap-panel .ap-badge { display:inline-flex; flex-wrap:wrap; align-items:center; justify-content:center; gap:10px; margin-bottom:12px; padding:8px 10px 8px 18px; border:1px solid rgba(255,150,41,.6); border-radius:99px; color:#fff; font:600 15px 'Plus Jakarta Sans',sans-serif; }
.ap-badge strong { padding:3px 18px; border-radius:99px; background:#fbbf24; color:#111; }
.ap-badge.needs_revision strong { background:#60a5fa; } .ap-badge.blocked strong { background:#f87171; }
.ap-button { display:flex; align-items:center; justify-content:center; gap:12px; width:100%; max-width:440px; min-height:60px; margin:8px auto 0; border-radius:18px; background:linear-gradient(110deg,#ed3024 0%,#ed3024 45%,#ff9629 160%); color:#fff; text-shadow:0 1px 3px rgba(0,0,0,.45); text-decoration:none; font:700 18px 'Plus Jakarta Sans',sans-serif; transition:filter .2s,transform .1s; }
.ap-button:hover { color:#fff; filter:brightness(1.08); } .ap-button:active { transform:translateY(1px); }
.ap-logout button { min-height:44px; margin-top:6px; padding:0 18px; border:0; background:none; color:#9ca3af; text-decoration:underline; cursor:pointer; }
.ap a:focus-visible, .ap button:focus-visible { outline:2px solid #ff9629; outline-offset:3px; }
@media (min-width:768px) and (max-height:860px) { .ap { padding:24px 16px; } .ap-panel { padding:18px 48px; font-size:14px; line-height:1.5; } .ap-logo { width:170px; } .ap-art { width:112px; margin:4px auto 0; } .ap h1 { font-size:30px; margin-bottom:2px; } .ap-panel .ap-lead { font-size:14px; } .ap-steps { margin-top:12px; } .ap-steps li { gap:4px; } .ap-steps li:not(:first-child)::before { top:21px; right:calc(50% + 30px); width:calc(100% - 60px); } .ap-steps li .material-icons-outlined { width:44px; height:44px; font-size:22px; } .ap-box { margin:10px auto; padding:9px 18px; } .ap-panel .ap-badge { padding-block:5px; margin-bottom:6px; } .ap-button { min-height:50px; margin-top:2px; } .ap-logout button { margin-top:0; min-height:36px; } }
@media (max-width:767px) { .ap { align-items:start; background-image:linear-gradient(rgba(8,8,8,.6),rgba(8,8,8,.8)), url('{{ asset('images/soundfresh-account-pending-bg.webp') }}'); } .ap-panel { padding:24px 16px; border-radius:22px; font-size:14px; } .ap-logo { width:170px; } .ap-art { width:130px; } .ap-steps li { font-size:12px; } .ap-steps li:not(:first-child)::before { right:calc(50% + 28px); width:calc(100% - 56px); top:22px; } .ap-steps li .material-icons-outlined { width:46px; height:46px; font-size:22px; } .ap-channels { flex-direction:column; gap:12px; } .ap-channels p { justify-content:flex-start; } .ap-channels p + p { border-left:0; border-top:1px solid rgba(255,255,255,.14); padding:12px 0 0; } .ap-button { max-width:none; } }
@media (prefers-reduced-motion:reduce) { .ap-panel { animation:none; } .ap-button { transition:none; } }
</style>
@endpush
