@extends('layouts.app')
@section('title')
{{ __('Analytics') }}
@endsection

@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $dec = fn ($v) => str_replace('.', ',', (string) $v);
    $delta = function ($v) use ($dec) {
        if ($v === null) return '<span class="flat">'.e(__('No previous period to compare')).'</span>';
        $up = $v >= 0;
        return '<span class="'.($up ? 'up' : 'down').'">'.($up ? '▲' : '▼').' '.$dec(abs($v)).'% <i>'.e(__('vs previous period')).'</i></span>';
    };
    $r = $d['revenue'];
    $statusColors = ['pending' => '#ca8a04', 'revision' => '#ea580c', 'review' => '#1d4ed8', 'uploading' => '#7c3aed', 'released' => '#15803d'];
    $catTotal = max(1, array_sum($d['catalog']['status']->all()));
    $bars = function ($items, $key) {
        $m = max(1, collect($items)->max($key));
        return collect($items)->map(fn ($i) => ['name' => $i->name, 'v' => (float) $i->$key, 'pct' => round((float) $i->$key / $m * 100)]);
    };
    $monthlyMax = max(1, $d['monthly']->max('streams'));
    $revMax = max(1, $d['monthly']->max('total'));
    $tabs = ['summary' => __('Summary'), 'streaming' => __('Streaming & Platforms'), 'revenue' => __('Revenue'), 'catalog' => __('Catalogue & Artists'), 'users' => __('Users'), 'publishing' => __('Publishing'), 'insight' => __('Insights')];
    $svc = ['aggregator' => 'Aggregator', 'publishing' => 'Publishing'];
    $month = fn ($ym) => \Carbon\Carbon::createFromFormat('!Y-m', $ym)->locale(app()->getLocale())->isoFormat('MMMM YYYY');
    $periodLabel = $d['range']['from'] ? $month($d['range']['from']).' – '.$month($d['range']['to']) : __('All data up to :m', ['m' => $month($d['range']['to'])]);
    $pub = $d['publishing'];
    $queue = (int) ($pub['status']['pending'] ?? 0) + (int) ($pub['status']['review'] ?? 0);
@endphp

@section('content')
<div class="an">
    <div class="an-top">
        <div><h1>{{ __('Analytics') }}</h1><p class="muted">{{ __('Aggregator and publishing performance across the whole platform.') }} <b>{{ $periodLabel }}</b></p></div>
    </div>

    @php $key = $d['range']['key']; $custom = str_contains($key, ':'); @endphp
    <form class="ov-fbar an-period" method="GET" action="{{ request()->url() }}">
        <label class="ov-f"><span>{{ __('Period') }}</span><div class="ov-sel"><select name="range">
            @foreach (['6' => __('Last 6 months'), '12' => __('Last 12 months'), 'ytd' => __('This year'), 'all' => __('All time'), 'custom' => __('Custom range')] as $k => $label)
                <option value="{{ $k }}" @selected($custom ? $k === 'custom' : $key === (string) $k)>{{ $label }}</option>
            @endforeach
        </select></div></label>
        <label class="ov-f" data-custom @if (!$custom) hidden @endif><span>{{ __('From month') }}</span><div class="ov-sel"><input type="month" name="from" value="{{ $d['range']['from'] }}" required @disabled(!$custom)></div></label>
        <label class="ov-f" data-custom @if (!$custom) hidden @endif><span>{{ __('To month') }}</span><div class="ov-sel"><input type="month" name="to" value="{{ $d['range']['to'] }}" required @disabled(!$custom)></div></label>
        <button type="submit" class="an-apply" data-custom @if (!$custom) hidden @endif>{{ __('Apply') }}</button>
        @foreach (request()->only(\App\Services\OverviewAnalytics::FILTERS) as $name => $value)
            @if (is_string($value) && $value !== '')<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
        @endforeach
    </form>

    <nav class="an-tabs" role="tablist" aria-label="{{ __('Analytics') }}">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" data-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </nav>

    {{-- Summary --}}
    <section class="an-pane is-on" data-pane="summary">
        @include('analytics._overview', ['ov' => $ov, 'insights' => $d['insights'], 'isAdmin' => true, 'exports' => $exports])
    </section>

    {{-- Streaming --}}
    <section class="an-pane" data-pane="streaming">
        <p class="an-intro">{{ __('Where people listen: which platforms and countries bring the most plays.') }}</p>
        <div class="an-g3">
            <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('Top platform') }}</span><strong>{{ $d['platforms']->first()->name ?? '-' }}</strong><small>{{ $d['platforms']->first() ? __(':n streams', ['n' => $n($d['platforms']->first()->streams)]) : '' }}</small></div>
            <div class="an-sec an-kpi" style="--a:#ea580c"><span>{{ __('Total streams') }}</span><strong>{{ $n($r['streams']) }}</strong>{!! $delta($r['change']['streams']) !!}</div>
            <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('Platforms with streams') }}</span><strong>{{ $d['platforms']->count() }}</strong><small>{{ __('Top 8 are shown below.') }}</small></div>
        </div>
        @include('analytics._streaming', ['ov' => $ov, 'isAdmin' => true])
    </section>

    {{-- Revenue --}}
    <section class="an-pane" data-pane="revenue">
        <p class="an-intro">{{ __('How much money came in, and how it is split between artists and SoundFresh.') }}</p>
        @include('analytics._royalty', ['ov' => $ov])
        @include('admin.analytics._money', compact('r', 'rp', 'delta'))
        <div class="an-g3">
            <div class="an-sec an-kpi" style="--a:#d97706"><span>{{ __('Per 1,000 streams') }}</span><strong>{{ $rp($r['per1000']) }}</strong>{!! $delta($r['change']['per1000']) !!}<small>{{ __('Average earning per 1,000 plays.') }}</small></div>
            <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('SoundFresh share') }}</span><strong>{{ $dec($r['systemShare']) }}%</strong><small>{{ __('Of total revenue.') }}</small></div>
            <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Report rows not settled') }}</span><strong>{{ $n($d['unsettled']['reports']) }}</strong><small>{{ $rp($d['unsettled']['amount']) }} {{ __('waiting to be matched') }}</small></div>
        </div>
        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Monthly revenue: users vs SoundFresh') }}</h2><small>{{ __('Million Rp. Each bar is the month\'s total, split into the two shares.') }}</small></div></div>
            <div class="an-chart" role="img" aria-label="{{ __('Monthly revenue: users vs SoundFresh') }}">@forelse ($d['monthly'] as $m)<div class="an-col"><div class="an-bw"><span>{{ number_format($m['total'] / 1e6, 1, ',', '.') }}</span><div class="st" style="height:{{ max(1, round($m['total'] / $revMax * 85)) }}%"><i style="flex:{{ max(0.001, $m['user']) }}"></i><i style="flex:{{ max(0.001, $m['system']) }}"></i></div></div><b>{{ $m['label'] }}</b></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div>
            <div class="an-legend"><span><i style="background:#ed3024"></i>{{ __('Users') }}</span><span><i style="background:#2563eb"></i>SoundFresh</span></div></div>
        @foreach ([['platforms', __('Revenue by platform'), __('Platform')], ['countries', __('Revenue by country'), __('Country')]] as [$k, $title, $col])
            <div class="an-sec"><div class="an-bar"><div><h2>{{ $title }}</h2><small>{{ __('Top 8, sorted by streams') }}</small></div></div><div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ $col }}</th><th class="num">{{ __('Streams') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Users') }}</th><th class="num">SoundFresh</th><th>{{ __('Split') }}</th></tr></thead><tbody>
                @forelse ($d[$k] as $p)<tr><td><b>{{ $p->name }}</b></td><td class="num">{{ $n($p->streams) }}</td><td class="num">{{ $rp($p->total) }}</td><td class="num">{{ $rp($p->user) }}</td><td class="num">{{ $rp($p->system) }}</td><td style="min-width:130px"><div class="an-split"><i style="width:{{ $p->total > 0 ? round($p->user / $p->total * 100) : 0 }}%"></i><i style="width:{{ $p->total > 0 ? round($p->system / $p->total * 100) : 0 }}%"></i></div></td></tr>@empty<tr><td colspan="6" class="muted">{{ __('No data yet') }}</td></tr>@endforelse
            </tbody></table></div></div>
        @endforeach
    </section>

    {{-- Catalogue --}}
    <section class="an-pane" data-pane="catalog">
        <p class="an-intro">{{ __('What is in the catalogue right now, and which tracks and artists perform best.') }}</p>
        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Current catalogue status') }}</h2><small>{{ __('Total :n releases in progress and live', ['n' => $n($catTotal)]) }}</small></div></div>
            <div class="an-split an-split-lg">@foreach ($d['catalog']['status'] as $s => $c)<i style="width:{{ $c / $catTotal * 100 }}%;background:{{ $statusColors[$s] }}" title="{{ __(config('release-status.'.$s.'.0')) }}: {{ $n($c) }}"></i>@endforeach</div>
            <div class="an-stg">
                @foreach ($d['catalog']['status'] as $s => $c)
                    <div class="an-st" style="--c:{{ $statusColors[$s] }}"><b><i></i>{{ __(config('release-status.'.$s.'.0')) }}</b><strong>{{ $n($c) }}</strong><small>{{ $dec(round($c / $catTotal * 100, 1)) }}% {{ __('of catalogue') }}</small></div>
                @endforeach
                <div class="an-st" style="--c:#0284c7"><b><i></i>{{ __('Total tracks') }}</b><strong>{{ $n($d['catalog']['tracks']) }}</strong><small>{{ __('songs across all releases') }}</small></div>
                <div class="an-st" style="--c:#9333ea"><b><i></i>{{ __('Total albums') }}</b><strong>{{ $n($d['catalog']['albums']) }}</strong><small>{{ __('releases of type album') }}</small></div>
            </div></div>
        <div class="an-g2e">
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Top tracks') }}</h2><small>{{ __('By streams in the period') }}</small></div></div><div class="an-scroll"><table class="an-grid"><thead><tr><th>#</th><th>{{ __('Track') }}</th><th class="num">{{ __('Streams') }}</th><th class="num">{{ __('Revenue') }}</th></tr></thead><tbody>
                @forelse ($d['topTracks'] as $t)<tr><td>{{ $loop->iteration }}</td><td><b>{{ $t->name }}</b></td><td class="num">{{ $n($t->streams) }}</td><td class="num">{{ $rp($t->total) }}</td></tr>@empty<tr><td colspan="4" class="muted">{{ __('No data yet') }}</td></tr>@endforelse</tbody></table></div></div>
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Top artists') }}</h2><small>{{ __('By streams in the period') }}</small></div></div><div class="an-scroll"><table class="an-grid"><thead><tr><th>#</th><th>{{ __('Artist') }}</th><th class="num">{{ __('Streams') }}</th><th class="num">{{ __('Revenue') }}</th></tr></thead><tbody>
                @forelse ($d['artists'] as $a)<tr><td>{{ $loop->iteration }}</td><td><b>{{ $a->name }}</b></td><td class="num">{{ $n($a->streams) }}</td><td class="num">{{ $rp($a->total) }}</td></tr>@empty<tr><td colspan="4" class="muted">{{ __('No data yet') }}</td></tr>@endforelse</tbody></table></div></div>
        </div>
    </section>

    {{-- Users --}}
    <section class="an-pane" data-pane="users">
        <p class="an-intro">{{ __('Who is on the platform, how fast it grows, and how many actually use the services.') }}</p>
        <div class="an-g3">
            <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('Registered users') }}</span><strong>{{ $n($d['users']['registered']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#7c3aed"><span>{{ __('Personal users') }}</span><strong>{{ $n($d['users']['personal']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#0891b2"><span>{{ __('Company users') }}</span><strong>{{ $n($d['users']['company']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('Verified') }}</span><strong>{{ $n($d['users']['verified']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#d97706"><span>{{ __('Not verified yet') }}</span><strong>{{ $n($d['users']['pending']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Artists without a release in 90 days') }}</span><strong>{{ $n($d['users']['inactive90']) }}</strong><small>{{ __('Verified aggregator artists to re-engage.') }}</small></div>
        </div>
        <div class="an-g2">
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('New users per month') }}</h2><small>{{ __('Last 6 months') }}</small></div></div><div class="an-chart" role="img" aria-label="{{ __('New users per month') }}">@php $um = max(1, collect($d['users']['newPerMonth'])->max('n')); @endphp @foreach ($d['users']['newPerMonth'] as $m)<div class="an-col"><div class="an-bw"><span>{{ $n($m['n']) }}</span><i style="height:{{ max(1, round($m['n'] / $um * 85)) }}%"></i></div><b>{{ $m['label'] }}</b></div>@endforeach</div></div>
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Feature usage') }}</h2><small>{{ __('Users with each feature on') }}</small></div></div><div class="an-rows">@php $fm = max(1, max($d['users']['features'])); @endphp @foreach (['aggregator' => 'Aggregator', 'publishing' => 'Publishing', 'mcn' => 'MCN'] as $k => $label)<div class="an-row"><span>{{ $label }}</span><span class="t"><i style="width:{{ round($d['users']['features'][$k] / $fm * 100) }}%"></i></span><span>{{ $n($d['users']['features'][$k]) }}</span></div>@endforeach</div></div>
        </div>
        <div class="an-g3">
            @foreach (['country' => __('Users by country'), 'province' => __('Users by province'), 'city' => __('Users by city')] as $k => $heading)
                @php $loc = $d['users']['locations'][$k]; $lm = max(1, ...array_values($loc['top']) ?: [1]); @endphp
                <div class="an-sec"><div class="an-bar"><div><h2>{{ $heading }}</h2><small>{{ __('Top 10, all time. :n profiles not filled in.', ['n' => $n($loc['blank'])]) }}</small></div></div>
                    <div class="an-rows an-places">@forelse ($loc['top'] as $place => $count)<div class="an-row"><span>{{ $place }}</span><span class="t"><i style="width:{{ round($count / $lm * 100) }}%"></i></span><span>{{ $n($count) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
            @endforeach
        </div>
        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Growth funnel') }}</h2><small>{{ __('from sign-up to using the services') }}</small></div></div><div class="an-rows">@php $fmax = max(1, max($d['funnel'])); @endphp @foreach (['registered' => __('Registered'), 'verified' => __('Verified'), 'released' => __('Has a published release'), 'publishing' => __('Uses Publishing'), 'active90' => __('Released in the last 90 days')] as $k => $label)<div class="an-row"><span>{{ $label }}</span><span class="t"><i style="width:{{ round($d['funnel'][$k] / $fmax * 100) }}%"></i></span><span>{{ $n($d['funnel'][$k]) }}</span></div>@endforeach</div></div>
    </section>

    {{-- Publishing --}}
    <section class="an-pane" data-pane="publishing">
        <p class="an-intro">{{ __('The publishing service on its own: requests, how many finish, and how many aggregator artists use it.') }}</p>
        <div class="an-g4">
            <div class="an-sec an-kpi" style="--a:#d97706"><span>{{ __('Total requests') }}</span><strong>{{ $n($pub['total']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('Completed') }}</span><strong>{{ $n($pub['completed']) }}</strong><small>{{ $dec($pub['completion']) }}% {{ __('of all requests') }}</small></div>
            <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('In the queue') }}</span><strong>{{ $n($queue) }}</strong><small>{{ __('Pending and under review.') }}</small></div>
            <div class="an-sec an-kpi" style="--a:#9333ea"><span>{{ __('Publishing penetration') }}</span><strong>{{ $dec($pub['penetration']) }}%</strong><small>{{ __('of aggregator artists') }}</small></div>
        </div>
        <div class="an-g2">
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Requests per month') }}</h2><small>{{ __('Last 6 months') }}</small></div></div><div class="an-chart" role="img" aria-label="{{ __('Requests per month') }}">@php $pm = max(1, collect($pub['perMonth'])->max('n')); @endphp @foreach ($pub['perMonth'] as $m)<div class="an-col"><div class="an-bw"><span>{{ $n($m['n']) }}</span><i style="height:{{ max(1, round($m['n'] / $pm * 85)) }}%"></i></div><b>{{ $m['label'] }}</b></div>@endforeach</div></div>
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Publishing status') }}</h2><small>{{ __('Requests per status') }}</small></div></div>
                @php $pc = ['pending' => '#ca8a04', 'review' => '#1d4ed8', 'completed' => '#15803d', 'rejected' => '#b91c1c', 'cancelled' => '#6b7280', 'expired' => '#6b7280', 'draft' => '#4b5563']; $pl = ['pending' => __('Pending'), 'review' => __('Under Review'), 'completed' => __('Completed'), 'rejected' => __('Rejected'), 'cancelled' => __('Cancelled'), 'expired' => __('Expired'), 'draft' => __('Draft')]; @endphp
                <div class="an-stg an-stg-2">@forelse ($pub['status'] as $s => $c)<div class="an-st" style="--c:{{ $pc[$s] ?? '#4b5563' }}"><b><i></i>{{ $pl[$s] ?? ucfirst($s) }}</b><strong>{{ $n($c) }}</strong></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
        </div>
    </section>

    {{-- Insights --}}
    <section class="an-pane" data-pane="insight" data-view="aggregator">
        <p class="an-intro">{{ __('What the numbers mean for SoundFresh as an aggregator and as a publisher, and what to do next.') }}
            <br><small class="muted">{{ __('Weekly edition, updated :at. Next update :next.', ['at' => $d['insightsAt']->locale(app()->getLocale())->isoFormat('D MMMM YYYY'), 'next' => $d['insightsAt']->copy()->startOfWeek()->addWeek()->locale(app()->getLocale())->isoFormat('dddd, D MMMM YYYY')]) }}</small></p>
        <div class="an-tabs an-views" role="group" aria-label="{{ __('Service') }}">
            @foreach (['aggregator', 'publishing'] as $k)
                <button type="button" data-show="{{ $k }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $svc[$k] }}</button>
            @endforeach
        </div>

        @foreach (['aggregator' => __('Aggregator insights'), 'publishing' => __('Publishing insights')] as $k => $heading)
            <div class="an-sec" data-svc="{{ $k }}"><div class="an-bar"><div><h2>{{ $heading }}</h2><small>{{ __('calculated from the data') }}</small></div></div><div class="an-ins an-ins-2">@include('admin.analytics._insights', ['items' => collect($d['insights'])->where('service', $k)])</div></div>
        @endforeach

        @foreach (['social' => __('Content planner: social media team'), 'marketing' => __('Content planner: marketing team')] as $k => $heading)
            <div class="an-sec"><div class="an-bar"><div><h2>{{ $heading }}</h2><small>{{ __('This week, built from your data. Ideas change every week.') }}</small></div></div>
                <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Day') }}</th><th>{{ __('Channel') }}</th><th>{{ __('Format') }}</th><th>{{ __('Content idea') }}</th><th>{{ __('Goal') }}</th></tr></thead><tbody>
                    @foreach ($d['plan'][$k] as $row)<tr><td><b>{{ $row['day'] }}</b></td><td>{{ $row['channel'] }}</td><td>{{ $row['format'] }}</td><td>{{ $row['idea'] }}</td><td>{{ $row['goal'] }}</td></tr>@endforeach
                </tbody></table></div></div>
        @endforeach

        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Suggested targets') }}</h2><small>{{ __('A starting point from a simple rule (+10% on averages, half the held-up releases, +10 points on publishing). Adjust to your plan.') }}</small></div></div>
            <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Indicator') }}</th><th>{{ __('Service') }}</th><th class="num">{{ __('Now') }}</th><th class="num">{{ __('Target') }}</th></tr></thead><tbody>
                @foreach ($d['targets'] as $t)<tr data-svc="{{ $t[1] }}"><td>{{ $t[0] }}</td><td><span class="an-chip is-{{ $t[1] }}">{{ $svc[$t[1]] }}</span></td><td class="num">{{ $t[2] }}</td><td class="num"><b>{{ $t[3] }}</b></td></tr>@endforeach
            </tbody></table></div></div>

        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('What sets SoundFresh apart') }}</h2></div></div><div class="an-ins an-ins-2">@foreach ($strategy['differentiators'] as [$t, $x])<div class="an-in is-good"><strong>{{ __($t) }}</strong><p>{{ __($x) }}</p></div>@endforeach</div></div>

        @foreach (['aggregator', 'publishing'] as $k)
            <div class="an-sec" data-svc="{{ $k }}"><div class="an-bar"><div><h2>{{ __('Marketing strategy: :s', ['s' => $svc[$k]]) }}</h2><small>{{ __('Promotion, target audience and how to measure it') }}</small></div></div>
                <div class="an-ins an-ins-2">@foreach ($strategy[$k] as [$step, $title, $text, $kpi])<div class="an-in"><div class="an-in-top"><span class="an-chip is-{{ $k }}">{{ __($step) }}</span></div><strong>{{ __($title) }}</strong><p>{{ __($text) }}</p><span class="an-kpi-line">KPI: {{ __($kpi) }}</span></div>@endforeach</div></div>
        @endforeach

        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Competitors in Indonesia') }}</h2><small>{{ __('research notes: verify before acting') }}</small></div></div>
            @foreach (['aggregator' => __('Aggregators & distribution'), 'publishing' => __('Publishing & royalty bodies')] as $k => $label)
                <div data-svc="{{ $k }}">
                <h3 class="an-sub">{{ $label }}</h3>
                <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Company') }}</th><th>{{ __('Type') }}</th><th>{{ __('Position / strength') }}</th><th>{{ __('Gap for SoundFresh') }}</th></tr></thead><tbody>
                    @foreach ($competitors[$k] as $c)<tr><td><b>{{ $c['name'] }}</b></td><td>{{ __($c['type']) }}</td><td>{{ __($c['strength']) }}</td><td>{{ __($c['gap']) }}</td></tr>@endforeach
                </tbody></table></div>
                </div>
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
            const insight = document.querySelector('[data-pane="insight"]');
            insight.querySelectorAll('[data-show]').forEach(b => b.addEventListener('click', () => {
                insight.dataset.view = b.dataset.show;
                insight.querySelectorAll('[data-show]').forEach(x => x.setAttribute('aria-pressed', x === b));
            }));
            const period = document.querySelector('.an-period');
            period.addEventListener('submit', () => { period.action = location.pathname + location.hash; });
            period.querySelector('[name="range"]').addEventListener('change', e => {
                const custom = e.target.value === 'custom';
                period.querySelectorAll('[data-custom]').forEach(el => el.hidden = !custom);
                period.querySelectorAll('[type="month"]').forEach(el => el.disabled = !custom);
                if (!custom) period.requestSubmit();
            });
            const start = location.hash.slice(1);
            if (document.querySelector('[data-pane="' + start + '"]')) show(start);
        })();
    </script>
@endpush
