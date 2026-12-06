@extends('layouts.app')
@section('title')
{{ __('Analytics') }}
@endsection

@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $delta = function ($v) {
        if ($v === null) return '';
        $up = $v >= 0;
        return '<span class="'.($up ? 'up' : 'down').'">'.($up ? '▲' : '▼').' '.str_replace('.', ',', (string) abs($v)).'% '.e(__('vs previous period')).'</span>';
    };
    $r = $d['revenue'];
    $statusColors = ['pending' => '#facc15', 'revision' => '#f97316', 'review' => '#1d4ed8', 'uploading' => '#7c3aed', 'released' => '#15803d'];
    $catTotal = max(1, array_sum($d['catalog']['status']->all()));
    $max = fn ($rows, $key) => max(1, collect($rows)->max($key));
    $rows = function ($items, $key) use ($n) {
        $m = max(1, collect($items)->max($key));
        return collect($items)->map(fn ($i) => ['name' => is_array($i) ? $i['name'] : $i->name, 'v' => (float) (is_array($i) ? $i[$key] : $i->$key), 'pct' => round((float) (is_array($i) ? $i[$key] : $i->$key) / $m * 100)]);
    };
    $monthlyMax = max(1, $d['monthly']->max('streams'));
    $revMax = max(1, $d['monthly']->max('total'));
    $tabs = ['summary' => __('Summary'), 'streaming' => __('Streaming & Platforms'), 'revenue' => __('Revenue'), 'catalog' => __('Catalogue & Artists'), 'users' => __('Users'), 'publishing' => __('Publishing'), 'insight' => __('Insights')];
    $level = ['high' => __('High'), 'medium' => __('Medium'), 'low' => __('Low')];
    $svc = ['aggregator' => 'Aggregator', 'publishing' => 'Publishing'];
@endphp

@section('content')
<div class="an">
    <div class="an-top">
        <div><h1>{{ __('Analytics') }}</h1><p class="muted">{{ __('Aggregator and publishing performance across the whole platform.') }}</p></div>
        <form method="GET" action="{{ route('admin.analytics.index') }}">
            <label class="visually-hidden" for="an-range">{{ __('Period') }}</label>
            <select id="an-range" name="range" onchange="this.form.submit()">
                @foreach (['6' => __('Last 6 months'), '12' => __('Last 12 months'), 'ytd' => __('This year'), 'all' => __('All time')] as $k => $label)
                    <option value="{{ $k }}" @selected($d['range']['key'] === $k)>{{ $label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <nav class="an-tabs" role="tablist" aria-label="{{ __('Analytics') }}">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" data-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </nav>

    {{-- Summary --}}
    <section class="an-pane is-on" data-pane="summary">
        @include('admin.analytics._money', compact('r', 'rp', 'delta'))
        <div class="an-g4">
            <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Total streams') }}</span><strong>{{ $n($r['streams']) }}</strong>{!! $delta($r['change']['streams']) !!}</div>
            <div class="an-sec an-kpi" style="--a:#22c55e"><span>{{ __('Per 1,000 streams') }}</span><strong>{{ $rp($r['per1000']) }}</strong>{!! $delta($r['change']['per1000']) !!}</div>
            <div class="an-sec an-kpi" style="--a:#3b82f6"><span>{{ __('Active releases (Published)') }}</span><strong>{{ $n($d['catalog']['status']['released']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#a855f7"><span>{{ __('Registered users') }}</span><strong>{{ $n($d['users']['registered']) }}</strong></div>
        </div>
        <div class="an-g2">
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Monthly streams') }}</h2></div>
                <div class="an-chart">@forelse ($d['monthly'] as $m)<div class="an-col"><span>{{ $n($m['streams']) }}</span><i style="height:{{ round($m['streams'] / $monthlyMax * 150) }}px"></i><b>{{ $m['label'] }}</b></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Top countries') }}</h2></div>
                <div class="an-rows">@forelse ($rows($d['countries']->take(5), 'streams') as $i)<div class="an-row"><span>{{ $i['name'] }}</span><span class="t"><i style="width:{{ $i['pct'] }}%"></i></span><span>{{ $n($i['v']) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
        </div>
        <div class="an-sec"><div class="an-bar"><h2>{{ __('Key insights') }}</h2></div><div class="an-ins">@include('admin.analytics._insights', ['items' => collect($d['insights'])->take(4)])</div></div>
    </section>

    {{-- Streaming --}}
    <section class="an-pane" data-pane="streaming">
        <div class="an-g3">
            <div class="an-sec an-kpi" style="--a:#1db954"><span>{{ __('Top platform') }}</span><strong>{{ $d['platforms']->first()->name ?? '-' }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#f97316"><span>{{ __('Total streams') }}</span><strong>{{ $n($r['streams']) }}</strong>{!! $delta($r['change']['streams']) !!}</div>
            <div class="an-sec an-kpi" style="--a:#3b82f6"><span>{{ __('Platforms with streams') }}</span><strong>{{ $d['platforms']->count() }}</strong></div>
        </div>
        <div class="an-sec"><div class="an-bar"><h2>{{ __('Streams by platform') }}</h2></div><div class="an-rows">@forelse ($rows($d['platforms'], 'streams') as $i)<div class="an-row"><span>{{ $i['name'] }}</span><span class="t"><i style="width:{{ $i['pct'] }}%"></i></span><span>{{ $n($i['v']) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
        <div class="an-sec"><div class="an-bar"><h2>{{ __('Streams by country') }}</h2></div><div class="an-rows">@forelse ($rows($d['countries'], 'streams') as $i)<div class="an-row"><span>{{ $i['name'] }}</span><span class="t"><i style="width:{{ $i['pct'] }}%"></i></span><span>{{ $n($i['v']) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
    </section>

    {{-- Revenue --}}
    <section class="an-pane" data-pane="revenue">
        @include('admin.analytics._money', compact('r', 'rp', 'delta'))
        <div class="an-g3">
            <div class="an-sec an-kpi" style="--a:#f59e0b"><span>{{ __('Per 1,000 streams') }}</span><strong>{{ $rp($r['per1000']) }}</strong>{!! $delta($r['change']['per1000']) !!}</div>
            <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Report rows not settled') }}</span><strong>{{ $n($d['unsettled']['reports']) }}</strong><span class="muted">{{ $rp($d['unsettled']['amount']) }}</span></div>
            <div class="an-sec an-kpi" style="--a:#a855f7"><span>{{ __('SoundFresh share') }}</span><strong>{{ str_replace('.', ',', (string) $r['systemShare']) }}%</strong></div>
        </div>
        <div class="an-sec"><div class="an-bar"><h2>{{ __('Monthly revenue: users vs SoundFresh') }}</h2><small>{{ __('Million Rp') }}</small></div>
            <div class="an-chart">@forelse ($d['monthly'] as $m)<div class="an-col"><span>{{ number_format($m['total'] / 1e6, 1, ',', '.') }}</span><div class="st" style="height:{{ round($m['total'] / $revMax * 150) }}px;grid-template-rows:{{ max(0.001, $m['user']) }}fr {{ max(0.001, $m['system']) }}fr"><i></i><i></i></div><b>{{ $m['label'] }}</b></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div>
            <div class="an-legend"><span><i style="background:#ed3024"></i>{{ __('Users') }}</span><span><i style="background:#3b82f6"></i>SoundFresh</span></div></div>
        <div class="an-sec"><div class="an-bar"><h2>{{ __('Revenue by platform') }}</h2></div><div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Platform') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Users') }}</th><th class="num">SoundFresh</th><th>{{ __('Split') }}</th></tr></thead><tbody>
            @forelse ($d['platforms'] as $p)<tr><td><b>{{ $p->name }}</b></td><td class="num">{{ $rp($p->total) }}</td><td class="num">{{ $rp($p->user) }}</td><td class="num">{{ $rp($p->system) }}</td><td style="min-width:130px"><div class="an-split"><i style="width:{{ $p->total > 0 ? round($p->user / $p->total * 100) : 0 }}%"></i><i style="width:{{ $p->total > 0 ? round($p->system / $p->total * 100) : 0 }}%"></i></div></td></tr>@empty<tr><td colspan="5" class="muted">{{ __('No data yet') }}</td></tr>@endforelse
        </tbody></table></div></div>
    </section>

    {{-- Catalogue --}}
    <section class="an-pane" data-pane="catalog">
        <div class="an-sec"><div class="an-bar"><h2>{{ __('Current catalogue status') }}</h2><small>{{ __('Total :n releases in progress and live', ['n' => $n($catTotal)]) }}</small></div>
            <div class="an-split" style="height:16px">@foreach ($d['catalog']['status'] as $s => $c)<i style="width:{{ $c / $catTotal * 100 }}%;background:{{ $statusColors[$s] }}"></i>@endforeach</div>
            <div class="an-stg">
                @foreach ($d['catalog']['status'] as $s => $c)
                    <div class="an-st" style="--c:{{ $statusColors[$s] }}"><b><i></i>{{ __(config('release-status.'.$s.'.0')) }}</b><strong>{{ $n($c) }}</strong><small>{{ str_replace('.', ',', (string) round($c / $catTotal * 100, 1)) }}% {{ __('of catalogue') }}</small></div>
                @endforeach
                <div class="an-st" style="--c:#0ea5e9"><b><i></i>{{ __('Total tracks') }}</b><strong>{{ $n($d['catalog']['tracks']) }}</strong><small>{{ __('songs across all releases') }}</small></div>
                <div class="an-st" style="--c:#a855f7"><b><i></i>{{ __('Total albums') }}</b><strong>{{ $n($d['catalog']['albums']) }}</strong><small>{{ __('releases of type album') }}</small></div>
            </div></div>
        <div class="an-g2e">
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Top tracks') }}</h2></div><div class="an-scroll"><table class="an-grid"><thead><tr><th>#</th><th>{{ __('Track') }}</th><th class="num">{{ __('Streams') }}</th><th class="num">{{ __('Revenue') }}</th></tr></thead><tbody>
                @forelse ($d['topTracks'] as $t)<tr><td>{{ $loop->iteration }}</td><td><b>{{ $t->name }}</b></td><td class="num">{{ $n($t->streams) }}</td><td class="num">{{ $rp($t->total) }}</td></tr>@empty<tr><td colspan="4" class="muted">{{ __('No data yet') }}</td></tr>@endforelse</tbody></table></div></div>
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Top artists') }}</h2></div><div class="an-scroll"><table class="an-grid"><thead><tr><th>#</th><th>{{ __('Artist') }}</th><th class="num">{{ __('Streams') }}</th><th class="num">{{ __('Revenue') }}</th></tr></thead><tbody>
                @forelse ($d['artists'] as $a)<tr><td>{{ $loop->iteration }}</td><td><b>{{ $a->name }}</b></td><td class="num">{{ $n($a->streams) }}</td><td class="num">{{ $rp($a->total) }}</td></tr>@empty<tr><td colspan="4" class="muted">{{ __('No data yet') }}</td></tr>@endforelse</tbody></table></div></div>
        </div>
    </section>

    {{-- Users --}}
    <section class="an-pane" data-pane="users">
        <div class="an-g4">
            <div class="an-sec an-kpi" style="--a:#3b82f6"><span>{{ __('Registered users') }}</span><strong>{{ $n($d['users']['registered']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#22c55e"><span>{{ __('Verified') }}</span><strong>{{ $n($d['users']['verified']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#f59e0b"><span>{{ __('Not verified yet') }}</span><strong>{{ $n($d['users']['pending']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Artists without a release in 90 days') }}</span><strong>{{ $n($d['users']['inactive90']) }}</strong></div>
        </div>
        <div class="an-g2">
            <div class="an-sec"><div class="an-bar"><h2>{{ __('New users per month') }}</h2></div><div class="an-chart">@php $um = max(1, collect($d['users']['newPerMonth'])->max('n')); @endphp @foreach ($d['users']['newPerMonth'] as $m)<div class="an-col"><span>{{ $n($m['n']) }}</span><i style="height:{{ round($m['n'] / $um * 150) }}px"></i><b>{{ $m['label'] }}</b></div>@endforeach</div></div>
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Feature usage') }}</h2></div><div class="an-rows">@php $fm = max(1, max($d['users']['features'])); @endphp @foreach (['aggregator' => 'Aggregator', 'publishing' => 'Publishing', 'mcn' => 'MCN'] as $k => $label)<div class="an-row"><span>{{ $label }}</span><span class="t"><i style="width:{{ round($d['users']['features'][$k] / $fm * 100) }}%"></i></span><span>{{ $n($d['users']['features'][$k]) }}</span></div>@endforeach</div></div>
        </div>
        <div class="an-sec"><div class="an-bar"><h2>{{ __('Growth funnel') }}</h2><small>{{ __('from sign-up to using the services') }}</small></div><div class="an-rows">@php $fmax = max(1, max($d['funnel'])); @endphp @foreach (['registered' => __('Registered'), 'verified' => __('Verified'), 'released' => __('Has a published release'), 'publishing' => __('Uses Publishing'), 'active90' => __('Released in the last 90 days')] as $k => $label)<div class="an-row"><span>{{ $label }}</span><span class="t"><i style="width:{{ round($d['funnel'][$k] / $fmax * 100) }}%"></i></span><span>{{ $n($d['funnel'][$k]) }}</span></div>@endforeach</div></div>
    </section>

    {{-- Publishing --}}
    <section class="an-pane" data-pane="publishing">
        @php $pub = $d['publishing']; $queue = (int) ($pub['status']['pending'] ?? 0) + (int) ($pub['status']['review'] ?? 0); @endphp
        <div class="an-g4">
            <div class="an-sec an-kpi" style="--a:#f59e0b"><span>{{ __('Total requests') }}</span><strong>{{ $n($pub['total']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#22c55e"><span>{{ __('Completed') }}</span><strong>{{ $n($pub['completed']) }}</strong><span class="muted">{{ str_replace('.', ',', (string) $pub['completion']) }}%</span></div>
            <div class="an-sec an-kpi" style="--a:#3b82f6"><span>{{ __('In the queue') }}</span><strong>{{ $n($queue) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#a855f7"><span>{{ __('Publishing penetration') }}</span><strong>{{ str_replace('.', ',', (string) $pub['penetration']) }}%</strong><span class="muted">{{ __('of aggregator artists') }}</span></div>
        </div>
        <div class="an-g2">
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Requests per month') }}</h2></div><div class="an-chart">@php $pm = max(1, collect($pub['perMonth'])->max('n')); @endphp @foreach ($pub['perMonth'] as $m)<div class="an-col"><span>{{ $n($m['n']) }}</span><i style="height:{{ round($m['n'] / $pm * 150) }}px"></i><b>{{ $m['label'] }}</b></div>@endforeach</div></div>
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Publishing status') }}</h2></div>
                @php $pc = ['pending' => '#facc15', 'review' => '#1d4ed8', 'completed' => '#15803d', 'rejected' => '#b91c1c', 'cancelled' => '#6b7280', 'expired' => '#6b7280', 'draft' => '#4b5563']; @endphp
                <div class="an-stg" style="grid-template-columns:repeat(2,minmax(0,1fr));margin-top:0">@forelse ($pub['status'] as $s => $c)<div class="an-st" style="--c:{{ $pc[$s] ?? '#4b5563' }}"><b><i></i>{{ __(ucfirst($s)) }}</b><strong>{{ $n($c) }}</strong></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
        </div>
    </section>

    {{-- Insights --}}
    <section class="an-pane" data-pane="insight">
        <div class="an-sec an-ai">
            <div class="an-bar"><h2>{{ __('AI analysis & strategy') }}</h2><small>@if ($ai) Gemini · {{ $ai['model'] ?? '' }} · {{ \Carbon\Carbon::parse($ai['generated_at'])->locale(app()->getLocale())->isoFormat('D MMM YYYY, HH.mm') }} @else Gemini @endif</small></div>
            <p class="muted" style="margin-bottom:12px">{{ __('The AI reads summary figures only (no names, ID numbers, bank details or other personal data) and drafts findings and strategy. Review before use.') }}</p>
            @if (session('ai_ok'))<p class="an-msg ok">{{ session('ai_ok') }}</p>@endif
            @if (session('ai_error'))<p class="an-msg err">{{ session('ai_error') }}</p>@endif
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                @if ($aiReady)
                    <form method="POST" action="{{ route('admin.analytics.ai') }}" onsubmit="this.querySelector('button').disabled=true">@csrf<input type="hidden" name="range" value="{{ $d['range']['key'] }}"><button class="an-btn is-main" type="submit" @disabled($aiLeft < 1)>{{ $ai ? __('Regenerate analysis') : __('Generate analysis') }}</button></form>
                    <small class="muted">{{ __(':n requests left today', ['n' => $aiLeft]) }}</small>
                @else
                    <span class="muted">{{ __('AI is not set up yet.') }}</span>
                @endif
                @can('manage-settings')<a class="an-btn" href="{{ route('admin.settings.index') }}">{{ __('AI settings') }}</a>@endcan
            </div>
        </div>

        @if ($ai)
            @php $res = $ai['result'] ?? []; @endphp
            @if (!empty($res['summary']))<div class="an-sec"><div class="an-bar"><h2>{{ __('Executive summary') }}</h2></div><p class="an-lead">{{ $res['summary'] }}</p></div>@endif
            <div class="an-g2e">
                @foreach (['aggregator' => 'Aggregator', 'publishing' => 'Publishing'] as $k => $label)
                    <div class="an-sec"><div class="an-bar"><h2>{{ __('Strategy: :s', ['s' => $label]) }}</h2></div>
                        <div class="an-ins">
                            @foreach ((array) data_get($res, $k.'.insights', []) as $line)<div class="an-in"><p>{{ is_string($line) ? $line : '' }}</p></div>@endforeach
                            @foreach ((array) data_get($res, $k.'.strategy', []) as $st)<div class="an-in is-good"><strong>{{ data_get($st, 'title') }}</strong><p>{{ data_get($st, 'detail') }}</p>@if (data_get($st, 'kpi'))<span class="an-chip">KPI: {{ data_get($st, 'kpi') }}</span>@endif</div>@endforeach
                        </div></div>
                @endforeach
            </div>
            @if (!empty($res['recommendations']))
                <div class="an-sec"><div class="an-bar"><h2>{{ __('Recommendations') }}</h2></div><div class="an-ins">
                    @foreach ($res['recommendations'] as $rec)<div class="an-in {{ data_get($rec, 'priority') === 'high' ? 'is-warn' : '' }}"><div><span class="an-chip">{{ $svc[data_get($rec, 'service')] ?? data_get($rec, 'service') }}</span> <span class="an-chip">{{ __('Priority') }}: {{ $level[data_get($rec, 'priority')] ?? data_get($rec, 'priority') }}</span></div><strong>{{ data_get($rec, 'title') }}</strong><p>{{ data_get($rec, 'detail') }}</p>@if (data_get($rec, 'impact'))<span class="an-chip">{{ data_get($rec, 'impact') }}</span>@endif</div>@endforeach
                </div></div>
            @endif
            @if (!empty($res['targets']))
                <div class="an-sec"><div class="an-bar"><h2>{{ __('Next quarter targets') }}</h2></div><div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Indicator') }}</th><th>{{ __('Service') }}</th><th class="num">{{ __('Now') }}</th><th class="num">{{ __('Target') }}</th></tr></thead><tbody>
                    @foreach ($res['targets'] as $t)<tr><td>{{ data_get($t, 'indicator') }}</td><td>{{ $svc[data_get($t, 'service')] ?? data_get($t, 'service') }}</td><td class="num">{{ data_get($t, 'current') }}</td><td class="num"><b>{{ data_get($t, 'target') }}</b></td></tr>@endforeach
                </tbody></table></div></div>
            @endif
        @endif

        <div class="an-g2e">
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Aggregator insights') }}</h2><small>{{ __('calculated from the data') }}</small></div><div class="an-ins">@include('admin.analytics._insights', ['items' => collect($d['insights'])->where('service', 'aggregator')])</div></div>
            <div class="an-sec"><div class="an-bar"><h2>{{ __('Publishing insights') }}</h2><small>{{ __('calculated from the data') }}</small></div><div class="an-ins">@include('admin.analytics._insights', ['items' => collect($d['insights'])->where('service', 'publishing')])</div></div>
        </div>

        <div class="an-sec"><div class="an-bar"><h2>{{ __('Competitors in Indonesia') }}</h2><small>{{ __('research notes: verify before acting') }}</small></div>
            @foreach (['aggregator' => __('Aggregators & distribution'), 'publishing' => __('Publishing & royalty bodies')] as $k => $label)
                <h3 class="muted" style="font-size:.9rem;margin:14px 0 6px">{{ $label }}</h3>
                <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Company') }}</th><th>{{ __('Type') }}</th><th>{{ __('Position / strength') }}</th><th>{{ __('Gap for SoundFresh') }}</th></tr></thead><tbody>
                    @foreach ($competitors[$k] as $c)<tr><td><b>{{ $c['name'] }}</b></td><td>{{ __($c['type']) }}</td><td>{{ __($c['strength']) }}</td><td>{{ __($c['gap']) }}</td></tr>@endforeach
                </tbody></table></div>
            @endforeach
        </div>
    </section>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-analytics.css') }}?v={{ filemtime(public_path('css/sf-analytics.css')) }}" rel="stylesheet" />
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
            if ((document.querySelector('[data-pane="' + start + '"]')) || {{ session('ai_ok') || session('ai_error') ? 'true' : 'false' }}) show(document.querySelector('[data-pane="' + start + '"]') ? start : 'insight');
        })();
    </script>
@endpush
