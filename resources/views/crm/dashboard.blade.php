@extends('layouts.app')
@section('title')
{{ __('CRM Dashboard') }}
@endsection

@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $chatUrl = fn ($c) => route($c->channel === 'web' ? 'admin.cs.web' : 'admin.cs.index', ['c' => $c->id]);
    $channel = fn (?string $c) => match ($c) { 'wa' => ['WhatsApp', 'chat', '#22c55e'], 'web' => ['Web Chat', 'language', '#3b82f6'], default => [__('Manual'), 'edit_note', '#64748b'] };

    // [colour, icon, label, value, change in percent, whether falling is good]
    $kpis = [
        ['#3b82f6', 'chat', __('Waiting for reply'), $n($waiting), null, true],
        ['#2563eb', 'clock', __('Average first reply (:d days)', ['d' => $days]), $reply === null ? '-' : __(':n min', ['n' => $n($reply)]), $replyChange, true],
        ['#22c55e', 'check', __('Resolved today'), $n($doneToday), $doneChange, false],
        ['#ff9629', 'warning', __('Waiting over 1 hour'), $n($overdue), null, true],
        ['#7c3aed', 'ticket', __('Overdue tickets'), $n($lateTickets), null, true],
        ['#f59e0b', 'star', __('Average rating (30 days)'), $rating === null ? '-' : number_format($rating, 1, ',', '.').' / 5', $ratingChange, false],
    ];

    // Trend chart, drawn on the server: 600 x 220, plot from x 32 to 592 and y 10 to 190.
    $series = [['chats', __('New chats'), '#7c3aed'], ['in', __('Tickets in'), '#ff9629'], ['done', __('Tickets resolved'), '#3b82f6']];
    $count = count($trend['labels']);
    $top = max(4, (int) ceil(max(array_merge(...array_values($trend['series']))) / 4) * 4);
    $x = fn (int $i) => round(32 + $i * 560 / max(1, $count - 1), 1);
    $y = fn (int $v) => round(190 - $v / $top * 180, 1);
    $every = (int) ceil($count / 7);

    $ticketParts = [['done', __('Resolved'), '#22c55e'], ['open', __('In progress'), '#3b82f6'], ['waiting', __('Waiting for artist'), '#eab308'], ['late', __('Overdue'), '#ef4444']];
    $ticketTotal = array_sum($tickets);
    $stops = [];
    $at = 0;
    foreach ($ticketParts as [$key, , $colour]) {
        if ($ticketTotal && $tickets[$key]) {
            $to = $at + $tickets[$key] / $ticketTotal * 100;
            $stops[] = "$colour {$at}% {$to}%";
            $at = $to;
        }
    }
    $sourceTotal = max(1, $sources->sum());
    $categoryTotal = max(1, $categories->sum());
    $replyParts = [['ai', 'Robot-SoundFresh', '#7c3aed'], ['staff', 'Staff', '#ff9629']];
    $replyTotal = $replies['ai'] + $replies['staff'];
    $aiShare = $replyTotal ? $replies['ai'] / $replyTotal * 100 : 0;
    $actionIcons = ['created' => 'chat', 'received' => 'chat', 'rated' => 'star', 'assigned' => 'person_add', 'status' => 'check_circle'];
@endphp

@section('content')
<div class="cs cd">
    <div class="cs-top">
        <div>
            <h1>{{ __('CRM Dashboard') }}</h1>
            <p>{{ __('Service for SoundFresh artists and labels.') }}</p>
        </div>
        <form method="GET" action="{{ route('crm.home') }}">
            <label class="visually-hidden" for="cd-days">{{ __('Period') }}</label>
            <select id="cd-days" name="days" class="cd-range" onchange="this.form.submit()">
                @foreach (\App\Services\CrmDashboard::RANGES as $d)<option value="{{ $d }}" @selected($d === $days)>{{ __('Last :n days', ['n' => $d]) }}</option>@endforeach
            </select>
            <noscript><button type="submit">{{ __('Show') }}</button></noscript>
        </form>
    </div>

    <div class="cd-kpis">
        @foreach ($kpis as [$colour, $icon, $label, $value, $change, $downGood])
            <div class="cd-kpi" style="--k:{{ $colour }}">
                <x-sf-icon :name="$icon" />
                <div>
                    <small>{{ $label }}</small>
                    <strong>{{ $value }}</strong>
                    @if ($change !== null)
                        <em class="{{ $change === 0 || ($change < 0) === $downGood ? 'good' : 'bad' }}" title="{{ __('Compared with the period before') }}">{{ $change > 0 ? '↑ +' : ($change < 0 ? '↓ ' : '') }}{{ $change }}%</em>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <div class="cd-row cd-row-a">
        <section class="cd-tile">
            <div class="cd-top">
                <h2>{{ __('Chats and tickets') }}</h2>
                <ul class="cd-keys">@foreach ($series as [, $label, $colour])<li><i style="background:{{ $colour }}"></i>{{ $label }}</li>@endforeach</ul>
            </div>
            <svg class="cd-chart" viewBox="0 0 600 220" role="img" aria-label="{{ __('Chats and tickets per day') }}">
                @foreach (range(0, 4) as $step)
                    <line x1="32" x2="592" y1="{{ $y((int) ($top / 4 * $step)) }}" y2="{{ $y((int) ($top / 4 * $step)) }}" class="cd-grid" />
                    <text x="24" y="{{ $y((int) ($top / 4 * $step)) + 4 }}" text-anchor="end">{{ (int) ($top / 4 * $step) }}</text>
                @endforeach
                @foreach ($series as [$key, $label, $colour])
                    @php($points = collect($trend['series'][$key])->map(fn ($v, $i) => $x($i).','.$y($v))->implode(' '))
                    <polygon points="32,190 {{ $points }} {{ $x($count - 1) }},190" fill="{{ $colour }}" opacity=".12" />
                    <polyline points="{{ $points }}" fill="none" stroke="{{ $colour }}" stroke-width="2.5" stroke-linejoin="round" />
                    @if ($count <= 30)
                        @foreach ($trend['series'][$key] as $i => $v)<circle cx="{{ $x($i) }}" cy="{{ $y($v) }}" r="3.5" fill="{{ $colour }}"><title>{{ $trend['labels'][$i] }} · {{ $label }}: {{ $v }}</title></circle>@endforeach
                    @endif
                @endforeach
                @foreach ($trend['labels'] as $i => $label)
                    @if ($i % $every === 0)<text x="{{ $x($i) }}" y="210" text-anchor="middle">{{ $label }}</text>@endif
                @endforeach
            </svg>
        </section>

        <section class="cd-tile">
            <h2>{{ __('Ticket status') }}</h2>
            <div class="cd-donutwrap">
                <div class="cd-donut" style="background:{{ $stops ? 'conic-gradient('.implode(',', $stops).')' : 'var(--ds-line)' }}" role="img" aria-label="{{ __(':n tickets', ['n' => $ticketTotal]) }}">
                    <div><small>Total</small><strong>{{ $n($ticketTotal) }}</strong><small>{{ __('Tickets') }}</small></div>
                </div>
                <ul class="cd-legend">
                    @foreach ($ticketParts as [$key, $label, $colour])
                        <li><i style="background:{{ $colour }}"></i>{{ $label }}<b>{{ $n($tickets[$key]) }}</b><span>{{ $ticketTotal ? round($tickets[$key] / $ticketTotal * 100) : 0 }}%</span></li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section class="cd-tile">
            <h2>{{ __('Where chats come from (:d days)', ['d' => $days]) }}</h2>
            <ul class="cd-bars">
                @foreach (['wa', 'web'] as $key)
                    @php([$label, $icon, $colour] = $channel($key))
                    @php($v = (int) ($sources[$key] ?? 0))
                    <li><span class="material-icons-outlined" aria-hidden="true">{{ $icon }}</span><span>{{ $label }}</span><i><u style="width:{{ $v / $sourceTotal * 100 }}%;background:{{ $colour }}"></u></i><em>{{ round($v / $sourceTotal * 100) }}%</em><b>{{ $n($v) }}</b></li>
                @endforeach
                @foreach (['Instagram' => 'alternate_email', 'Email' => 'mail'] as $label => $icon)
                    <li class="is-off"><span class="material-icons-outlined" aria-hidden="true">{{ $icon }}</span><span>{{ $label }}</span><small>{{ __('Not connected yet') }}</small></li>
                @endforeach
            </ul>
        </section>
    </div>

    <div class="cd-row cd-row-b">
        <section class="cd-tile">
            <h2>{{ __('Top issues (:d days)', ['d' => $days]) }}</h2>
            <ul class="cd-bars is-plain">
                @forelse ($categories as $key => $v)
                    <li><span>{{ __(\App\Models\Cs\Conversation::CATEGORIES[$key] ?? $key) }}</span><i><u style="width:{{ $v / $categories->max() * 100 }}%"></u></i><b>{{ $n($v) }} ({{ round($v / $categoryTotal * 100) }}%)</b></li>
                @empty
                    <li class="cd-none">{{ __('No categorised chats yet.') }}</li>
                @endforelse
            </ul>
        </section>

        <section class="cd-tile cd-scroll">
            <h2>{{ __('Team load') }}</h2>
            <table class="cd-tbl">
                <thead><tr><th>Staff</th><th>{{ __('Open') }}</th><th>{{ __('In progress') }}</th><th>{{ __('Resolved') }}</th><th title="{{ __('First reply within one hour') }}">SLA</th></tr></thead>
                <tbody>
                    @forelse ($team as $row)
                        <tr><td>{{ $row['name'] }}</td><td>{{ $row['new'] }}</td><td>{{ $row['busy'] }}</td><td>{{ $row['done'] }}</td>
                            <td>@if ($row['sla'] === null) - @else <span class="cd-pill" style="--p:{{ $row['sla'] >= 90 ? '#15803d' : ($row['sla'] >= 70 ? '#b45309' : '#dc2626') }}">{{ $row['sla'] }}%</span> @endif</td></tr>
                    @empty
                        <tr><td colspan="5">{{ __('No conversations yet. Incoming messages appear here.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="cd-tile">
            <h2>{{ __('Robot and staff replies (:d days)', ['d' => $days]) }}</h2>
            <div class="cd-donutwrap">
                <div class="cd-donut" style="background:{{ $replyTotal ? "conic-gradient(#7c3aed 0 {$aiShare}%, #ff9629 {$aiShare}% 100%)" : 'var(--ds-line)' }}" role="img" aria-label="{{ __(':n replies', ['n' => $replyTotal]) }}">
                    <div><small>Total</small><strong>{{ $n($replyTotal) }}</strong><small>{{ __('Replies') }}</small></div>
                </div>
                <ul class="cd-legend">
                    @foreach ($replyParts as [$key, $label, $colour])
                        <li><i style="background:{{ $colour }}"></i>{{ $label }}<b>{{ $n($replies[$key]) }}</b><span>{{ $replyTotal ? round($replies[$key] / $replyTotal * 100) : 0 }}%</span></li>
                    @endforeach
                    <li><i style="background:#ef4444"></i>{{ __('Handed to staff by AI') }}<b>{{ $n($replies['handoff']) }}</b></li>
                </ul>
            </div>
        </section>
    </div>

    <div class="cd-row cd-row-c">
        <section class="cd-tile cd-scroll">
            <div class="cd-top"><h2>{{ __('Latest tickets') }}</h2><a href="{{ route('crm.tickets.index') }}">{{ __('See all') }} →</a></div>
            <table class="cd-tbl">
                <thead><tr><th>#{{ __('Ticket') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Contact') }}</th><th>{{ __('Source') }}</th><th>Status</th><th>{{ __('Time') }}</th></tr></thead>
                <tbody>
                    @forelse ($latestTickets as $t)
                        @php([$label, $icon] = $channel($t->chat?->channel))
                        @php([$state, $stateColour] = \App\Models\Cs\Ticket::STATUSES[$t->status] ?? [$t->status, '#64748b'])
                        <tr>
                            <td><a href="{{ route('crm.tickets.edit', $t) }}">SF-{{ $t->id }}</a></td>
                            <td>{{ $t->subject }}</td>
                            <td>{{ $t->chat?->displayName() ?? $t->user?->name ?? '-' }}</td>
                            <td><span class="material-icons-outlined" title="{{ $label }}" aria-label="{{ $label }}">{{ $icon }}</span></td>
                            <td><span class="cd-pill" style="--p:{{ $t->status === 'waiting' ? '#a16207' : $stateColour }}">{{ __($state) }}</span></td>
                            <td>{{ $t->created_at->diffForHumans(null, true) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">{{ __('No tickets yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="cd-tile">
            <div class="cd-top"><h2>{{ __('Active conversations') }}</h2><a href="{{ route('admin.cs.web') }}">{{ __('See all') }} →</a></div>
            <ul class="cd-list">
                @forelse ($active as $c)
                    <li><a href="{{ $chatUrl($c) }}">
                        <span class="cd-av">{{ $c->initials() }}</span>
                        <span class="cd-txt"><b>{{ $c->displayName() }}</b><small>{{ $c->last_preview }}</small></span>
                        <span class="cd-end"><time>{{ $c->last_message_at?->format($c->last_message_at->isToday() ? 'H:i' : 'd/m') }}</time>@if ($c->unread_count)<span class="cd-count">{{ $c->unread_count }}</span>@endif</span>
                    </a></li>
                @empty
                    <li class="cd-none">{{ __('No open conversations.') }}</li>
                @endforelse
            </ul>
        </section>

        <section class="cd-tile">
            <h2>{{ __('Recent activity') }}</h2>
            <ul class="cd-list">
                @forelse ($activity as $a)
                    <li><a @if ($a['chat']) href="{{ $chatUrl($a['chat']) }}" @endif>
                        <span class="cd-av is-icon"><span class="material-icons-outlined" aria-hidden="true">{{ $actionIcons[$a['action']] ?? 'history' }}</span></span>
                        <span class="cd-txt">{{ $a['text'] }}</span>
                        <span class="cd-end"><time>{{ $a['at']->diffForHumans(null, true) }}</time></span>
                    </a></li>
                @empty
                    <li class="cd-none">{{ __('No activity yet.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-cs.css') }}?v={{ filemtime(public_path('css/sf-cs.css')) }}" rel="stylesheet" />
    <link href="{{ URL::asset('css/sf-crm-dash.css') }}?v={{ filemtime(public_path('css/sf-crm-dash.css')) }}" rel="stylesheet" />
@endpush
