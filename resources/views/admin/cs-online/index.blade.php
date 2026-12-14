@extends('layouts.app')
@section('title')
{{ $channel === 'web' ? 'Web Chat' : 'WhatsApp' }}
@endsection

@php
    $keep = array_filter(['q' => $filters['q']]);
    $tabs = ['all' => [__('All'), $stats['all']], 'unread' => [__('Unread'), $stats['unread']], 'assigned' => [__('Assigned to me'), $stats['mine']], 'done' => [__('Resolved'), $stats['done']]];
    $statuses = \App\Models\Cs\Conversation::STATUSES;
    $categories = \App\Models\Cs\Conversation::CATEGORIES;
    $pollFilters = ['q' => $filters['q'], 'tab' => $filters['tab'], 'page' => $list->currentPage(), 'channel' => $channel];
    $activityText = fn ($a) => match ($a->action) {
        'created' => $channel === 'web' ? __('New conversation from web chat') : __('New conversation from WhatsApp'),
        'received' => $channel === 'web' ? __('Message received (web chat)') : __('Message received (WhatsApp)'),
        'assigned' => $a->detail ? __('Assigned to :name', ['name' => $a->detail]) : __('Assignment removed'),
        'priority' => __('Priority set to :p', ['p' => $a->detail === 'high' ? __('High') : __('Normal')]),
        'status' => __('Status set to :s', ['s' => __($statuses[$a->detail][0] ?? (string) $a->detail)]),
        'rated' => __('Rating :n of 5', ['n' => $a->detail]),
        'reopened' => __('Artist continued the chat'),
        'ai_assigned' => __('Assigned to AI'),
        'ai_stopped' => __('Staff took over from the AI'),
        'ai_handoff' => __('AI could not answer, back to staff'),
        'category' => $a->detail ? __('Category set to :c', ['c' => __($categories[$a->detail] ?? $a->detail)]) : __('Category removed'),
        default => $a->action,
    };
@endphp

@section('content')
<div class="cs {{ $current ? 'has-chat' : '' }}">
    <div class="cs-top">
        <div>
            <h1>{{ $channel === 'web' ? 'Web Chat' : 'WhatsApp' }}</h1>
            <p>{{ $channel === 'web' ? __('Messages artists send from their dashboard.') : __('All WhatsApp conversations with artists in one place.') }}</p>
        </div>
        <div class="cs-kpis">
            <div class="cs-kpi" style="--k:#FF9629"><span class="material-icons-outlined" aria-hidden="true">mark_email_unread</span><div><small>{{ __('Unread') }}</small><strong data-count="unread">{{ number_format($stats['unread'], 0, ',', '.') }}</strong></div></div>
            <div class="cs-kpi" style="--k:#3b82f6"><span class="material-icons-outlined" aria-hidden="true">schedule</span><div><small>{{ __('Waiting for reply') }}</small><strong data-count="waiting">{{ number_format($stats['waiting'], 0, ',', '.') }}</strong></div></div>
            <div class="cs-kpi" style="--k:#ED3024"><span class="material-icons-outlined" aria-hidden="true">priority_high</span><div><small>{{ __('High priority') }}</small><strong data-count="high">{{ number_format($stats['high'], 0, ',', '.') }}</strong></div></div>
        </div>
    </div>

    @if (session('status'))<p class="cs-msg ok" role="status">{{ session('status') }}</p>@endif
    @if (session('error'))<p class="cs-msg err" role="alert">{{ session('error') }}</p>@endif
    @if ($errors->any())<p class="cs-msg err" role="alert">{{ $errors->first() }}</p>@endif
    @if ($channel === 'wa' && ! config('services.whatsapp.url'))
        <p class="cs-msg err" role="alert">{{ __('The WhatsApp gateway is not set up, so replies cannot be sent.') }}
            @can('manage-settings')<a href="{{ route('admin.settings.index') }}#wa">{{ __('Open Settings') }}</a>@endcan</p>
    @endif

    <div class="cs-grid">
        {{-- Conversation list --}}
        <aside class="cs-col cs-side" aria-label="{{ __('Conversations') }}">
            <form class="cs-find" method="GET" action="{{ route($inboxRoute) }}" role="search">
                <span class="material-icons-outlined" aria-hidden="true">search</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Search name, number or message...') }}" aria-label="{{ __('Search conversations') }}">
                @if ($filters['tab'] !== 'all')<input type="hidden" name="tab" value="{{ $filters['tab'] }}">@endif
            </form>
            <nav class="cs-tabs" aria-label="{{ __('Filter') }}">
                @foreach ($tabs as $key => [$label, $n])
                    <a href="{{ route($inboxRoute, $keep + ($key === 'all' ? [] : ['tab' => $key])) }}" class="{{ $filters['tab'] === $key ? 'is-on' : '' }}" @if ($filters['tab'] === $key) aria-current="page" @endif>
                        {{ $label }} (<span data-count="{{ $key === 'assigned' ? 'mine' : $key }}">{{ number_format($n, 0, ',', '.') }}</span>)
                    </a>
                @endforeach
            </nav>
            <div class="cs-list" id="cs-list">
                @include('admin.cs-online._list')
            </div>
        </aside>

        {{-- Chat --}}
        <section class="cs-col cs-chat" aria-label="{{ __('Chat') }}">
            @if ($current)
                <div class="cs-bar">
                    <a class="cs-back" href="{{ route($inboxRoute, $keep + ($filters['tab'] === 'all' ? [] : ['tab' => $filters['tab']])) }}" aria-label="{{ __('Back to conversations') }}"><span class="material-icons-outlined">arrow_back</span></a>
                    <button type="button" class="cs-av" data-bs-toggle="modal" data-bs-target="#cs-profile" title="{{ __('Contact profile') }}" aria-label="{{ __('Contact profile') }}">{{ $current->initials() }}</button>
                    <div class="cs-who">
                        <div><b>{{ $current->displayName() }}</b>
                            @if ($current->user)<span class="cs-pill is-art">{{ __('Artist') }}</span>@endif
                            <span class="cs-pill" style="--p:{{ $statuses[$current->status][1] ?? '#64748b' }}">{{ __($statuses[$current->status][0] ?? $current->status) }}</span>
                            @if ($current->priority === 'high')<span class="cs-pill is-hi">{{ __('High priority') }}</span>@endif
                            @if ($aiActive)<span class="cs-pill" style="--p:#7C3AED">{{ __('Handled by AI') }}</span>@endif
                        </div>
                        <small>{{ $current->contactLabel() }}</small>
                    </div>
                    <form class="cs-done" method="POST" action="{{ route('admin.cs.update', $current) }}">
                        @csrf
                        <input type="hidden" name="status" value="{{ $current->status === 'done' ? 'open' : 'done' }}">
                        <button type="submit" class="cs-link">{{ $current->status === 'done' ? __('Reopen') : __('Mark resolved') }}</button>
                    </form>
                    @can('delete-cs-chats')
                        <form method="POST" action="{{ route('admin.cs.destroy', $current) }}" data-confirm="{{ __('Delete the chat with :name and all its messages? This cannot be undone.', ['name' => $current->displayName()]) }}" onsubmit="return confirm(this.dataset.confirm)">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="cs-link cs-del"><span class="material-icons-outlined" aria-hidden="true">delete</span>{{ __('Delete chat') }}</button>
                        </form>
                    @endcan
                </div>

                <div class="cs-msgs" id="cs-msgs" aria-live="polite">
                    @include('admin.cs-online._messages', ['prevDate' => null])
                    @if ($messages->isEmpty())<p class="cs-none">{{ __('No messages yet.') }}</p>@endif
                </div>

                <form class="cs-cmp" id="cs-cmp" method="POST" action="{{ route('admin.cs.send', $current) }}">
                    @csrf
                    @include('crm._quoting')
                    <div class="cs-sug" id="cs-sug" hidden aria-label="{{ __('Earlier answers') }}"></div>
                    <label class="visually-hidden" for="cs-body">{{ __('Message') }}</label>
                    <textarea id="cs-body" name="body" rows="1" maxlength="4000" required placeholder="{{ __('Write a message...') }}"></textarea>
                    <select id="cs-tpl" aria-label="{{ __('Reply template') }}">
                        <option value="">{{ __('Template') }}</option>
                        @foreach ($templates as $label => $text)<option value="{{ $text }}">{{ $label }}</option>@endforeach
                        @if ($articles->isNotEmpty())
                            <optgroup label="{{ __('Knowledge base') }}">
                                @foreach ($articles as $title => $text)<option value="{{ $text }}">{{ $title }}</option>@endforeach
                            </optgroup>
                        @endif
                    </select>
                    <select name="category" form="cs-cat-form" data-autosubmit aria-label="{{ __('Category') }}">
                        <option value="">{{ __('Category') }}</option>
                        @foreach ($categories as $key => $label)<option value="{{ $key }}" @selected($current->category === $key)>{{ __($label) }}</option>@endforeach
                    </select>
                    <select name="assigned_to" form="cs-move-form" data-autosubmit aria-label="{{ __('Transfer chat') }}">
                        <option value="" disabled selected>{{ __('Transfer chat') }}</option>
                        @foreach ($agents->where('id', '!=', current_user()->id)->where('id', '!=', $current->assigned_to) as $agent)<option value="{{ $agent->id }}">{{ $agent->name }}</option>@endforeach
                    </select>
                    @if ($aiOn)<button type="submit" class="cs-link" form="cs-ai-form" name="do" value="{{ $aiActive ? 'take' : 'assign' }}">{{ $aiActive ? __('Take over') : __('Assign to AI') }}</button>@endif
                    <button type="submit" class="cs-link" formaction="{{ route('admin.cs.note', $current) }}" title="{{ __('Only staff can see notes') }}">{{ __('Note') }}</button>
                    <button type="submit" class="cs-send" aria-label="{{ __('Send') }}"><span class="material-icons-outlined">send</span></button>
                </form>
                <form id="cs-ai-form" method="POST" action="{{ route('admin.cs.ai', $current) }}" hidden>@csrf</form>
                @foreach (['cs-cat-form', 'cs-move-form'] as $formId)
                    <form id="{{ $formId }}" method="POST" action="{{ route('admin.cs.update', $current) }}" hidden>@csrf<input type="hidden" name="q" value="{{ $filters['q'] }}"><input type="hidden" name="tab" value="{{ $filters['tab'] }}"></form>
                @endforeach
            @else
                <div class="cs-empty">
                    <span class="material-icons-outlined" aria-hidden="true">forum</span>
                    <h2>{{ __('Choose a conversation') }}</h2>
                    <p>{{ __('Pick a chat on the left to read and reply. New messages appear automatically.') }}</p>
                </div>
            @endif
        </section>

        {{-- Contact profile --}}
        @if ($current)
            @php $profile = $current->user?->profile; @endphp
            <div class="modal fade" id="cs-profile" tabindex="-1" aria-labelledby="cs-profile-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content cs-col cs-prof">
                <div class="cs-acts"><h2 id="cs-profile-title">{{ __('Contact profile') }}</h2><button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
                <div class="cs-who-big">
                    <span class="cs-av" aria-hidden="true">{{ $current->initials() }}</span>
                    <div>
                        <b>{{ $current->displayName() }}</b>
                        <small>{{ $current->user ? __('User ID :id', ['id' => $current->user->id]) : __('Not linked to an artist') }}</small>
                    </div>
                    @if ($profile?->status)<span class="cs-pill is-ok">{{ __(ucfirst($profile->status)) }}</span>@endif
                </div>
                <ul class="cs-facts">
                    @if ($current->user)<li><span class="material-icons-outlined" aria-hidden="true">mail</span>{{ $current->user->email }}</li>@endif
                    @if ($channel === 'wa')<li><span class="material-icons-outlined" aria-hidden="true">call</span>+{{ $current->phone }}</li>@endif
                    @if ($current->rating)<li><span class="material-icons-outlined" aria-hidden="true">star</span>{{ __('Rating :n of 5', ['n' => $current->rating]) }}</li>@endif
                    @if ($current->rating_note)<li><span class="material-icons-outlined" aria-hidden="true">chat</span>{{ $current->rating_note }}</li>@endif
                    @if ($channel === 'wa' && $current->name && $current->user)<li><span class="material-icons-outlined" aria-hidden="true">badge</span>{{ __('WhatsApp name: :name', ['name' => $current->name]) }}</li>@endif
                </ul>

                <form class="cs-sec" method="POST" action="{{ route('admin.cs.update', $current) }}">
                    @csrf
                    <input type="hidden" name="q" value="{{ $filters['q'] }}"><input type="hidden" name="tab" value="{{ $filters['tab'] }}">
                    <label>{{ __('Status') }}
                        <select name="status" data-autosubmit>
                            @foreach ($statuses as $key => [$label])<option value="{{ $key }}" @selected($current->status === $key)>{{ __($label) }}</option>@endforeach
                        </select>
                    </label>
                    <label>{{ __('Category') }}
                        <select name="category" data-autosubmit>
                            <option value="">{{ __('Not set') }}</option>
                            @foreach ($categories as $key => $label)<option value="{{ $key }}" @selected($current->category === $key)>{{ __($label) }}</option>@endforeach
                        </select>
                    </label>
                    <label>{{ __('Assigned to') }}
                        <select name="assigned_to" data-autosubmit>
                            <option value="">{{ __('Nobody') }}</option>
                            @foreach ($agents as $agent)<option value="{{ $agent->id }}" @selected($current->assigned_to === $agent->id)>{{ $agent->name }}</option>@endforeach
                        </select>
                    </label>
                    <label>{{ __('Priority') }}
                        <select name="priority" data-autosubmit>
                            <option value="normal" @selected($current->priority === 'normal')>{{ __('Normal') }}</option>
                            <option value="high" @selected($current->priority === 'high')>{{ __('High') }}</option>
                        </select>
                    </label>
                    <noscript><button type="submit" class="cs-link">{{ __('Save') }}</button></noscript>
                </form>

                <div class="cs-sec">
                    <a class="cs-link" href="{{ route('crm.tickets.create', ['c' => $current->id]) }}">{{ __('Create ticket') }}</a>
                </div>

                @if ($current->user)
                    <div class="cs-sec">
                        <h3>{{ __('Quick actions') }}</h3>
                        <a class="cs-link" href="{{ route('crm.contacts.show', $current->user->id) }}"><span class="material-icons-outlined" aria-hidden="true">open_in_new</span>{{ __('Full profile') }}</a>
                    </div>
                @endif

                <div class="cs-sec">
                    <h3>{{ __('Recent activity') }}</h3>
                    <ol class="cs-act">
                        @forelse ($activities as $a)
                            <li><span>{{ $activityText($a) }}@if ($a->user)<small>{{ $a->user->name }}</small>@endif</span><time>{{ $a->created_at->isToday() ? __('Today, :t', ['t' => $a->created_at->format('H:i')]) : $a->created_at->translatedFormat('j M Y, H:i') }}</time></li>
                        @empty
                            <li><span>{{ __('No activity yet.') }}</span></li>
                        @endforelse
                    </ol>
                </div>

                @if ($profile)
                    @include('crm._account', ['profile' => $profile, 'limit' => 3])
                @endif
            </div>
            </div>
            </div>
        @endif
    </div>
</div>
    <div class="modal fade" id="cs-forward" tabindex="-1" aria-labelledby="cs-forward-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content cs-tile">
                <form class="cs-tpl" method="POST">
                    @csrf
                    <h2 id="cs-forward-title">{{ __('Forward to staff') }}</h2>
                    <label>{{ __('Staff') }}
                    <select name="to" required>
                        <option value="">{{ __('Choose a colleague') }}</option>
                        @foreach ($agents as $agent)@if ($agent->id !== current_user()->id)<option value="{{ $agent->id }}">{{ $agent->name }}</option>@endif @endforeach
                    </select>
                    </label>
                    <label>{{ __('Note') }}
                    <textarea name="note" rows="3" maxlength="1000" placeholder="{{ __('Optional') }}"></textarea>
                    </label>
                    <div class="cs-acts justify-content-end">
                        <button type="button" class="cs-link" data-bs-dismiss="modal">{{ __('Close') }}</button>
                        <button type="submit" class="cs-link cs-go">{{ __('Forward') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
@endpush

@push('script')
<script>
(function () {
    const past = @json($pastAnswers ?? []);
    const pollUrl = @json(route('admin.cs.poll')), current = @json($current?->id), filters = @json($pollFilters);
    const box = document.getElementById('cs-msgs'), list = document.getElementById('cs-list'), form = document.getElementById('cs-cmp');
    let lastId = box ? Math.max(0, ...[...box.querySelectorAll('[data-id]')].map(e => +e.dataset.id)) : 0;
    const nearBottom = () => !box || box.scrollHeight - box.scrollTop - box.clientHeight < 120;
    const toBottom = () => { if (box) box.scrollTop = box.scrollHeight; };
    const append = html => { if (!html) return; box.querySelector('.cs-none')?.remove(); box.insertAdjacentHTML('beforeend', html); };
    toBottom();
    // Popups live directly under <body>, above Bootstrap's backdrop; .cs keeps their styles.
    const layer = document.createElement('div');
    layer.className = 'cs';
    layer.append(...document.querySelectorAll('#cs-forward, #cs-profile'));
    document.body.append(layer);
    document.getElementById('cs-forward')?.addEventListener('show.bs.modal', e => { e.target.querySelector('form').action = e.relatedTarget.dataset.url; });

    document.querySelectorAll('[data-autosubmit]').forEach(s => s.addEventListener('change', () => s.form.submit()));

    if (form) {
        const body = form.querySelector('textarea'), tpl = document.getElementById('cs-tpl'), btn = form.querySelector('.cs-send');
        const grow = () => { body.style.height = 'auto'; body.style.height = Math.min(body.scrollHeight, 160) + 'px'; };
        body.addEventListener('input', grow);
        // What staff answered before, while typing. textContent only: these are other people's words.
        const sug = document.getElementById('cs-sug');
        const suggest = () => {
            const words = body.value.toLowerCase().split(/\s+/).filter(w => w.length > 2);
            const hits = !words.length || words.length > 12 ? [] : past.filter(p => words.every(w => (p.q + ' ' + p.a).toLowerCase().includes(w)) && p.a !== body.value).slice(0, 3);
            sug.replaceChildren(...hits.map(p => {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = p.a;
                b.title = p.q;
                b.addEventListener('click', () => { body.value = p.a; sug.hidden = true; grow(); body.focus(); });
                return b;
            }));
            sug.hidden = !hits.length;
        };
        body.addEventListener('input', suggest);
        form.addEventListener('cs:sent', () => { sug.hidden = true; });
        body.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); } });
        tpl.addEventListener('change', () => { if (tpl.value) { body.value = body.value ? body.value + '\n' + tpl.value : tpl.value; tpl.value = ''; grow(); body.focus(); } });
        form.addEventListener('submit', async e => {
            e.preventDefault();
            const url = e.submitter?.getAttribute('formaction') || form.action;
            if (!body.value.trim() || btn.disabled) return;
            btn.disabled = true;
            try {
                const res = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) });
                if (!res.ok) throw new Error(res.status);
                const data = await res.json();
                append(data.html); lastId = Math.max(lastId, data.id); body.value = ''; form.dispatchEvent(new Event('cs:sent')); grow(); toBottom();
            } catch (err) { alert(@json(__('The message could not be saved. Check your connection and try again.'))); }
            finally { btn.disabled = false; body.focus(); }
        });
    }

    // Retry a failed reply without reloading.
    box?.addEventListener('submit', async e => {
        if (!e.target.classList.contains('cs-retry')) return;
        e.preventDefault();
        const bubble = e.target.closest('.cs-b');
        e.target.querySelector('button').disabled = true;
        const res = await fetch(e.target.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(e.target) });
        if (res.ok) { const tmp = document.createElement('div'); tmp.innerHTML = (await res.json()).html; bubble.replaceWith(tmp.querySelector('.cs-b')); }
        else e.target.querySelector('button').disabled = false;
    });

    async function poll() {
        if (document.visibilityState !== 'visible') return;
        const params = new URLSearchParams({ after: lastId });
        if (current) params.set('c', current);
        Object.entries(filters).forEach(([k, v]) => { if (v && v !== 'all') params.set(k, v); });
        try {
            const res = await fetch(pollUrl + '?' + params, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json(), stick = nearBottom();
            Object.entries(data.stats).forEach(([k, v]) => document.querySelectorAll('[data-count="' + k + '"]').forEach(el => el.textContent = v.toLocaleString('id-ID')));
            list.innerHTML = data.list;
            if (box && data.messages) {
                const fresh = document.createElement('div'); fresh.innerHTML = data.messages;
                fresh.querySelectorAll('[data-id]').forEach(el => { if (box.querySelector('[data-id="' + el.dataset.id + '"]')) el.remove(); });
                if (fresh.querySelector('.cs-b.in')) window.sfBell?.();
                append(fresh.innerHTML);
                if (stick) toBottom();
            }
            lastId = Math.max(lastId, data.last_id);
        } catch (err) { /* offline: try again next tick */ }
    }
    setInterval(poll, 5000);
    document.addEventListener('visibilitychange', poll);
})();
</script>
@endpush
