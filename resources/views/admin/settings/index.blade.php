@extends('layouts.app')
@section('title')
{{ __('Settings') }}
@endsection

@php
    // [section, title, help, fields]; field = [name, label, type, help]
    $sections = [
        'wa' => [__('WhatsApp gateway'), __('Used for WhatsApp notifications to artists and admins.'), $wa, [
            ['url', __('Gateway URL'), 'url', __('Base address, for example https://wa.example.com. The app calls /send-message on it.')],
            ['number', __('Sender number'), 'text', __('The device number registered at the gateway, for example 6281234567890.')],
            ['token', __('API key'), 'secret', null],
            ['verify_ssl', __('Verify SSL certificate'), 'bool', __('Turn off only if the gateway uses a self-signed certificate. Off means the API key can be intercepted.')],
        ]],
        'mail' => [__('Email (SMTP)'), __('For Google: smtp.gmail.com, port 587, your Gmail address, and an App Password (16 characters, needs 2-step verification), not your Gmail password.'), $mail, [
            ['host', __('SMTP host'), 'text', null],
            ['port', __('Port'), 'number', __('587 uses TLS (STARTTLS), 465 uses SSL.')],
            ['username', __('Username'), 'text', null],
            ['password', __('Password / App Password'), 'secret', null],
            ['from_address', __('Sender email'), 'email', null],
            ['from_name', __('Sender name'), 'text', null],
        ]],
        'ftp' => [__('Backup (FTP WD Cloud)'), __('Released WAV files older than 7 days are copied here daily, verified with SHA-256, then deleted from the server.'), $ftp, [
            ['host', __('FTP host'), 'text', __('IP address or domain of the WD Cloud, without ftp://.')],
            ['port', __('Port'), 'number', null],
            ['root', __('Root folder'), 'text', __('Base folder on the WD Cloud, for example /SoundFresh. Files go to <root>/tracks/.')],
            ['username', __('Username'), 'text', null],
            ['password', __('Password'), 'secret', null],
            ['ssl', __('Use FTPS (SSL)'), 'bool', __('Turn off only if the WD Cloud does not support FTPS.')],
            ['passive', __('Passive mode'), 'bool', __('Usually on, especially behind a router.')],
        ]],
    ];
@endphp

@section('content')
<div class="an sf-set">
    <div class="an-top"><div><h1>{{ __('Settings') }}</h1><p class="muted">{{ __('Connections to WhatsApp, email and the WAV backup server. Empty fields use the server .env file.') }}</p></div></div>

    @if (session('status'))<p class="an-msg ok" role="status">{{ session('status') }}</p>@endif
    @if (session('test_ok'))<p class="an-msg ok" role="status">{{ session('test_ok') }}</p>@endif
    @if (session('test_error'))<p class="an-msg err" role="alert">{{ session('test_error') }}</p>@endif
    @if ($errors->any())<p class="an-msg err" role="alert">{{ $errors->first() }}</p>@endif

    <nav class="an-tabs" role="tablist" aria-label="{{ __('Settings') }}">
        @foreach ($sections as $key => [$title])
            <button type="button" role="tab" data-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $title }}</button>
        @endforeach
        <button type="button" role="tab" data-tab="aggregators" aria-selected="false">{{ __('Aggregators') }}</button>
    </nav>

    @foreach ($sections as $key => [$title, $help, $v, $fields])
        @php $fromDb = collect($fields)->contains(fn ($f) => $f[2] === 'secret' ? $v[$f[0]] : ($v[$f[0]] ?? null) !== null); @endphp
        <section class="an-pane {{ $loop->first ? 'is-on' : '' }}" data-pane="{{ $key }}">
            <form method="POST" action="{{ route('admin.settings.update', $key) }}" class="an-sec" autocomplete="off">
                @csrf
                <div class="an-bar">
                    <div><h2>{{ $title }}</h2><small>{{ $help }}</small></div>
                    <span class="sf-set-src {{ $fromDb ? 'is-db' : '' }}">{{ $fromDb ? __('From Settings') : __('From .env') }}</span>
                </div>

                <div class="an-fields sf-set-grid">
                    @foreach ($fields as [$name, $label, $type, $fhelp])
                        @if ($type === 'bool')
                            @php $on = old($name, $v[$name] !== null ? $v[$name] === '1' : (bool) $v[$name.'_env']); @endphp
                            <label class="an-sw sf-set-wide">
                                <input type="hidden" name="{{ $name }}" value="0">
                                <input type="checkbox" name="{{ $name }}" value="1" @checked($on)>
                                <span>{{ $label }}@if ($fhelp)<small>{{ $fhelp }}</small>@endif</span>
                            </label>
                        @elseif ($type === 'secret')
                            <label>{{ $label }}
                                <input type="password" name="{{ $name }}" autocomplete="new-password" spellcheck="false"
                                       placeholder="{{ $v[$name] ? __('Saved. Leave empty to keep it.') : __('Not saved yet (uses .env if set)') }}">
                                <small>{{ __('Stored encrypted. It is never shown again.') }}</small>
                            </label>
                            @if ($v[$name])
                                <label class="an-sw"><input type="checkbox" name="remove_secret" value="1"><span>{{ __('Remove the saved :field', ['field' => mb_strtolower($label)]) }}</span></label>
                            @endif
                        @else
                            <label>{{ $label }}
                                <input type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $v[$name]) }}" spellcheck="false"
                                       @if ($type === 'number') min="1" max="65535" @endif
                                       placeholder="{{ $v[$name.'_env'] !== null && $v[$name.'_env'] !== '' ? __('.env: :value', ['value' => $v[$name.'_env']]) : '' }}">
                                @if ($fhelp)<small>{{ $fhelp }}</small>@endif
                            </label>
                        @endif
                    @endforeach
                </div>

                <div class="sf-set-foot">
                    <label class="sf-set-pw">{{ __('Your account password') }}
                        <input type="password" name="current_password" autocomplete="current-password" required>
                        <small>{{ __('Required to save. Not needed for the test.') }}</small>
                    </label>
                    <div class="sf-set-btns">
                        <button class="an-btn" type="submit" formaction="{{ route('admin.settings.test', $key) }}" formnovalidate>{{ __('Test connection') }}</button>
                        <button class="an-btn is-main" type="submit">{{ __('Save') }}</button>
                    </div>
                </div>
            </form>
            @if ($key === 'wa')
                <form method="POST" action="{{ route('admin.settings.webhook') }}" class="an-sec sf-set-hook" autocomplete="off">
                    @csrf
                    <div class="an-bar"><div><h2>{{ __('Webhook for CS Online') }}</h2><small>{{ __('Paste this URL into the webhook field of your device in MPWA, so incoming chats appear in CS Online. Keep it private: anyone with the URL can post messages.') }}</small></div></div>
                    @if ($webhookUrl)
                        <div class="sf-set-url">
                            <input type="text" value="{{ $webhookUrl }}" readonly aria-label="{{ __('Webhook URL') }}" id="sf-hook-url">
                            <button class="an-btn" type="button" data-copy="#sf-hook-url">{{ __('Copy') }}</button>
                        </div>
                    @else
                        <p class="muted">{{ __('No webhook URL yet.') }}</p>
                    @endif
                    <div class="sf-set-foot">
                        <label class="sf-set-pw">{{ __('Your account password') }}
                            <input type="password" name="webhook_password" autocomplete="current-password" required>
                        </label>
                        <button class="an-btn {{ $webhookUrl ? '' : 'is-main' }}" type="submit">{{ $webhookUrl ? __('Create a new URL') : __('Create webhook URL') }}</button>
                    </div>
                    @if ($webhookUrl)<small>{{ __('Creating a new URL stops the old one immediately.') }}</small>@endif
                </form>
            @endif
        </section>
    @endforeach
    @include('admin.settings.aggregators')
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-analytics.css') }}?v={{ filemtime(public_path('css/sf-analytics.css')) }}" rel="stylesheet" />
    <style>
        html[data-bs-theme] body.sf-app .sf-set { max-width:920px; margin:0 auto; }
        html[data-bs-theme] body.sf-app .sf-set-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
        html[data-bs-theme] body.sf-app .sf-set-wide { grid-column:1 / -1; }
        html[data-bs-theme] body.sf-app .sf-set-grid .an-sw span { display:grid; gap:2px; }
        html[data-bs-theme] body.sf-app .sf-set-grid .an-sw small { font-weight:500; color:var(--ds-text-2); }
        html[data-bs-theme] body.sf-app .sf-set-src { flex:none; padding:4px 10px; border-radius:99px; font-size:.75rem; font-weight:700; background:var(--ds-muted-surface); color:var(--ds-text-2); border:1px solid var(--ds-line); }
        html[data-bs-theme] body.sf-app .sf-set-src.is-db { background:rgba(34,197,94,.14); color:var(--an-good); border-color:transparent; }
        html[data-bs-theme] body.sf-app .sf-set-foot { display:flex; flex-wrap:wrap; gap:14px; align-items:flex-end; justify-content:space-between; margin-top:18px; padding-top:16px; border-top:1px solid var(--ds-line); }
        html[data-bs-theme] body.sf-app .sf-set-pw { display:grid; gap:6px; flex:1 1 260px; max-width:360px; font-weight:600; }
        html[data-bs-theme] body.sf-app .sf-set-pw small { font-weight:500; color:var(--ds-text-2); }
        html[data-bs-theme] body.sf-app .sf-set-btns { display:flex; flex-wrap:wrap; gap:10px; }
        html[data-bs-theme] body.sf-app .sf-set-hook { margin-top:16px; }
        html[data-bs-theme] body.sf-app .sf-set-url { display:flex; gap:10px; }
        html[data-bs-theme] body.sf-app .sf-set-url input { flex:1; min-width:0; font-family:ui-monospace,Consolas,monospace; font-size:.85rem; }
        @media (max-width:640px) { html[data-bs-theme] body.sf-app .sf-set-grid { grid-template-columns:minmax(0,1fr); } html[data-bs-theme] body.sf-app .sf-set-btns { width:100%; } html[data-bs-theme] body.sf-app .sf-set-btns .an-btn { flex:1; } }
    </style>
@endpush

@push('script')
    <script>
        (function () {
            const tabs = document.querySelectorAll('.an-tabs [data-tab]'), panes = document.querySelectorAll('.an-pane');
            function show(key) {
                tabs.forEach(t => t.setAttribute('aria-selected', t.dataset.tab === key));
                panes.forEach(p => p.classList.toggle('is-on', p.dataset.pane === key));
                history.replaceState(null, '', '#' + key);
            }
            tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));
            const start = location.hash.slice(1);
            if (document.querySelector('[data-pane="' + start + '"]')) show(start);
            document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', () => {
                const input = document.querySelector(b.dataset.copy);
                input.select();
                navigator.clipboard?.writeText(input.value);
                b.textContent = @json(__('Copied'));
            }));
        })();
    </script>
@endpush
