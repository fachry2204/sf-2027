@extends('layouts.app')
@section('title')
{{ __('My Analytics') }}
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
    $bars = function ($items, $key) {
        $m = max(1, collect($items)->max($key));
        return collect($items)->map(fn ($i) => ['name' => $i->name, 'v' => (float) $i->$key, 'pct' => round((float) $i->$key / $m * 100)]);
    };
    $month = fn ($ym) => \Carbon\Carbon::createFromFormat('!Y-m', $ym)->locale(app()->getLocale())->isoFormat('MMMM YYYY');
    $periodLabel = $d['hasData'] ? ($d['range']['from'] ? $month($d['range']['from']).' – '.$month($d['range']['to']) : __('All data up to :m', ['m' => $month($d['range']['to'])])) : '';
    $r = $d['revenue'];
    $sel = $d['selected'];
    $monthlyMax = max(1, $d['monthly']->max('streams'));
    $revMax = max(1, $d['monthly']->max('revenue'));
    $statusColors = ['pending' => '#ca8a04', 'revision' => '#ea580c', 'review' => '#1d4ed8', 'uploading' => '#7c3aed', 'released' => '#15803d'];
    $pill = fn ($s) => '<span class="an-pill" style="background:'.e($statusColors[$s] ?? '#4b5563').'">'.e(__(config('release-status.'.$s.'.0', ucfirst($s)))).'</span>';
    $tabs = ['summary' => __('Summary'), 'releases' => __('My Releases'), 'detail' => __('Release Detail'), 'revenue' => __('Earnings'), 'insight' => __('Insights')];
    if ($d['publishing']) $tabs['publishing'] = __('Publishing');
    $rangeQs = fn (array $extra = []) => array_merge(['range' => $d['range']['key']], $extra);
@endphp

@section('content')
<div class="an">
    <div class="an-top">
        <div><h1>{{ __('My Analytics') }}</h1><p class="muted">{{ __('Track how your releases are played and what they earn you.') }} @if ($periodLabel)<b>{{ $periodLabel }}</b>@endif</p></div>
        <form method="GET" action="{{ route('analytics.index') }}">
            <label for="an-range">{{ __('Period') }}</label>
            <select id="an-range" name="range" onchange="this.form.submit()">
                @foreach (['6' => __('Last 6 months'), '12' => __('Last 12 months'), 'ytd' => __('This year'), 'all' => __('All time')] as $k => $label)
                    <option value="{{ $k }}" @selected($d['range']['key'] === $k)>{{ $label }}</option>
                @endforeach
            </select>
            <a class="an-btn" href="{{ route('analytics.index', $rangeQs(['csv' => 1])) }}">{{ __('Download CSV') }}</a>
        </form>
    </div>

    @unless ($d['hasData'] || $d['totalReleases'])
        <div class="an-sec"><p class="muted">{{ __('No data yet') }}. {{ __('Your numbers appear here after the first distribution report is received.') }}</p></div>
    @endunless

    <nav class="an-tabs" role="tablist" aria-label="{{ __('My Analytics') }}">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" data-tab="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </nav>

    {{-- Summary --}}
    <section class="an-pane is-on" data-pane="summary">
        <p class="an-intro">{{ __('The short version: how much your songs are played, what you earn, and where your releases stand.') }}</p>
        <div class="an-g4">
            <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Total streams') }}</span><strong>{{ $n($r['streams']) }}</strong>{!! $delta($r['change']['streams']) !!}<small>{{ __('Plays on all platforms.') }}</small></div>
            <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('Your earnings') }}</span><strong>{{ $rp($r['revenue']) }}</strong>{!! $delta($r['change']['revenue']) !!}<small>{{ __('Your share, after the split.') }}</small></div>
            <div class="an-sec an-kpi" style="--a:#d97706"><span>{{ __('Per 1,000 streams') }}</span><strong>{{ $rp($r['per1000']) }}</strong>{!! $delta($r['change']['per1000']) !!}<small>{{ __('Average earning per 1,000 plays.') }}</small></div>
            <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('Live releases') }}</span><strong>{{ $n($d['status']['released']) }} / {{ $n($d['totalReleases']) }}</strong><small>{{ __(':n releases still in progress.', ['n' => $n($d['totalReleases'] - $d['status']['released'])]) }}</small></div>
        </div>
        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Your release status') }}</h2></div><a class="an-btn" href="{{ route('releases.index') }}">{{ __('See all releases') }}</a></div>
            <div class="an-stg">
                @foreach ($d['status'] as $s => $c)
                    <div class="an-st" style="--c:{{ $statusColors[$s] }}"><b><i></i>{{ __(config('release-status.'.$s.'.0')) }}</b><strong>{{ $n($c) }}</strong></div>
                @endforeach
            </div></div>
        <div class="an-g2">
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Monthly streams') }}</h2><small>{{ __('Plays per month') }}</small></div></div>
                <div class="an-chart" role="img" aria-label="{{ __('Monthly streams') }}">@forelse ($d['monthly'] as $m)<div class="an-col"><div class="an-bw"><span>{{ $n($m['streams']) }}</span><i style="height:{{ max(1, round($m['streams'] / $monthlyMax * 85)) }}%"></i></div><b>{{ $m['label'] }}</b></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Top tracks') }}</h2><small>{{ __('By streams') }}</small></div></div>
                <div class="an-rows">@forelse ($bars($d['topTracks'], 'streams') as $i)<div class="an-row"><span>{{ $i['name'] }}</span><span class="t"><i style="width:{{ $i['pct'] }}%"></i></span><span>{{ $n($i['v']) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
        </div>
        <div class="an-g2e">
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Top platforms') }}</h2><small>{{ __('Where your songs are played most') }}</small></div></div>
                <div class="an-rows">@forelse ($bars($d['platforms'], 'streams') as $i)<div class="an-row"><span>{{ $i['name'] }}</span><span class="t"><i style="width:{{ $i['pct'] }}%"></i></span><span>{{ $n($i['v']) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Listener countries') }}</h2><small>{{ __('From distribution reports') }}</small></div></div>
                <div class="an-rows">@forelse ($bars($d['countries'], 'streams') as $i)<div class="an-row"><span>{{ $i['name'] }}</span><span class="t"><i style="width:{{ $i['pct'] }}%"></i></span><span>{{ $n($i['v']) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
        </div>
    </section>

    {{-- My Releases --}}
    <section class="an-pane" data-pane="releases">
        <p class="an-intro">{{ __('All your releases with streams, earnings and status. Open the Release Detail tab for one release.') }}</p>
        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Release performance') }}</h2><small>{{ __('Sorted by streams in this period') }}</small></div></div>
            <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Release') }}</th><th>{{ __('Type') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Streams') }}</th><th class="num">{{ __('Change') }}</th><th class="num">{{ __('Earnings') }}</th></tr></thead><tbody>
                @forelse ($d['releases'] as $x)
                    <tr><td><a href="{{ route('analytics.index', $rangeQs(['release' => $x->id])) }}#detail"><b>{{ $x->title }}</b></a></td><td>{{ ucfirst((string) $x->type) }}</td><td>{!! $pill($x->status) !!}</td>
                        <td class="num">{{ $x->streams ? $n($x->streams) : '–' }}</td>
                        <td class="num">@if ($x->change !== null)<span class="{{ $x->change >= 0 ? 'up' : 'down' }}">{{ $x->change >= 0 ? '▲' : '▼' }} {{ $dec(abs($x->change)) }}%</span>@else –@endif</td>
                        <td class="num">{{ $x->revenue ? $rp($x->revenue) : '–' }}</td></tr>
                @empty<tr><td colspan="6" class="muted">{{ __('No data yet') }}</td></tr>@endforelse
            </tbody></table></div></div>
    </section>

    {{-- Release detail --}}
    <section class="an-pane" data-pane="detail">
        <p class="an-intro">{{ __('Everything about one release: its journey, its listeners and its earnings.') }}</p>
        @if ($sel)
            @php
                $rel = $sel['release'];
                $order = ['pending' => 1, 'revision' => 1, 'review' => 2, 'uploading' => 3, 'released' => 4];
                $stepNo = $order[$rel->status] ?? 1;
                $steps = [__('Submitted'), __('Reviewed'), __('Uploaded to platforms'), __('Live')];
                $selMax = max(1, $sel['monthly']->max('streams'));
                $top = $sel['platforms']->first();
                $totalPl = max(1, $sel['platforms']->sum('streams'));
            @endphp
            <div class="an-sec"><form method="GET" action="{{ route('analytics.index') }}" class="an-pick">
                <input type="hidden" name="range" value="{{ $d['range']['key'] }}">
                <label for="an-rel">{{ __('Release') }}</label>
                <select id="an-rel" name="release" onchange="this.form.action += '#detail'; this.form.submit()">
                    @foreach ($d['releases'] as $x)<option value="{{ $x->id }}" @selected($x->id === $rel->id)>{{ $x->title }} ({{ ucfirst((string) $x->type) }})</option>@endforeach
                </select>
                {!! $pill($rel->status) !!}
                @if ($rel->upc)<small class="muted">UPC {{ $rel->upc }}</small>@endif
            </form></div>
            <div class="an-g4">
                <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Streams') }}</span><strong>{{ $n($sel['total']['streams']) }}</strong><small>{{ __('Since release') }}</small></div>
                <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('Earnings') }}</span><strong>{{ $rp($sel['total']['revenue']) }}</strong><small>{{ __('Your share, since release') }}</small></div>
                <div class="an-sec an-kpi" style="--a:#d97706"><span>{{ __('Per 1,000 streams') }}</span><strong>{{ $rp($sel['total']['per1000']) }}</strong></div>
                <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('Active platforms') }}</span><strong>{{ $n($sel['platforms']->count()) }}</strong>@if ($top)<small>{{ __(':p is :s% of streams.', ['p' => $top->name, 's' => round($top->streams / $totalPl * 100)]) }}</small>@endif</div>
            </div>
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Release journey') }}</h2><small>{{ __('From submission to live') }}</small></div></div>
                @if ($rel->status === 'revision')<p class="an-note">{{ __('This release needs a revision before it can continue.') }}</p>@endif
                <div class="an-steps">@foreach ($steps as $i => $label)<div class="an-step {{ $i + 1 < $stepNo || ($rel->status === 'released') ? 'done' : ($i + 1 === $stepNo ? 'now' : '') }}">{{ ($i + 1 < $stepNo || $rel->status === 'released') ? '✓ ' : '' }}{{ $label }}</div>@endforeach</div></div>
            <div class="an-g2">
                <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Monthly streams') }}</h2><small>{{ __('Last 12 months with data') }}</small></div></div>
                    <div class="an-chart" role="img" aria-label="{{ __('Monthly streams') }}">@forelse ($sel['monthly'] as $m)<div class="an-col"><div class="an-bw"><span>{{ $n($m['streams']) }}</span><i style="height:{{ max(1, round($m['streams'] / $selMax * 85)) }}%"></i></div><b>{{ $m['label'] }}</b></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
                <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Platforms') }}</h2><small>{{ __('For this release') }}</small></div></div>
                    <div class="an-rows">@forelse ($bars($sel['platforms'], 'streams') as $i)<div class="an-row"><span>{{ $i['name'] }}</span><span class="t"><i style="width:{{ $i['pct'] }}%"></i></span><span>{{ $n($i['v']) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
            </div>
            <div class="an-g2e">
                <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Listener countries') }}</h2></div></div>
                    <div class="an-rows">@forelse ($bars($sel['countries'], 'streams') as $i)<div class="an-row"><span>{{ $i['name'] }}</span><span class="t"><i style="width:{{ $i['pct'] }}%"></i></span><span>{{ $n($i['v']) }}</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
                <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Tracks in this release') }}</h2></div></div>
                    <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Track') }}</th><th class="num">{{ __('Streams') }}</th><th class="num">{{ __('Earnings') }}</th></tr></thead><tbody>
                        @foreach ($sel['tracks'] as $t)<tr><td><b>{{ $t->title }}</b>@if ($t->isrc)<br><small class="muted">ISRC {{ $t->isrc }}</small>@endif</td><td class="num">{{ $n($t->streams) }}</td><td class="num">{{ $rp($t->revenue) }}</td></tr>@endforeach
                    </tbody></table></div></div>
            </div>
        @else
            <div class="an-sec"><p class="muted">{{ __('No data yet') }}</p></div>
        @endif
    </section>

    {{-- Earnings --}}
    <section class="an-pane" data-pane="revenue">
        <p class="an-intro">{{ __('What you earned from your streams. Payouts are shown in My Transactions.') }}</p>
        <div class="an-g3">
            <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('Earnings this period') }}</span><strong>{{ $rp($r['revenue']) }}</strong>{!! $delta($r['change']['revenue']) !!}</div>
            <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('Earnings all time') }}</span><strong>{{ $rp($r['allTime']) }}</strong></div>
            <div class="an-sec an-kpi" style="--a:#d97706"><span>{{ __('Latest month') }}</span><strong>{{ $r['lastMonth'] ? $rp($r['lastMonth']['revenue']) : '–' }}</strong>@if ($r['lastMonth'])<small>{{ $r['lastMonth']['label'] }}</small>@endif</div>
        </div>
        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Monthly earnings') }}</h2><small>{{ __('Your share in Rupiah') }}</small></div><a class="an-btn" href="{{ route('settlements.index') }}">{{ __('Open My Transactions') }}</a></div>
            <div class="an-chart" role="img" aria-label="{{ __('Monthly earnings') }}">@forelse ($d['monthly'] as $m)<div class="an-col"><div class="an-bw"><span>{{ $n($m['revenue']) }}</span><i style="height:{{ max(1, round($m['revenue'] / $revMax * 85)) }}%"></i></div><b>{{ $m['label'] }}</b></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div></div>
        <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Earnings per platform') }}</h2></div></div>
            <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Platform') }}</th><th class="num">{{ __('Streams') }}</th><th class="num">{{ __('Earnings') }}</th><th class="num">{{ __('Per 1,000 streams') }}</th></tr></thead><tbody>
                @forelse ($d['platforms'] as $p)<tr><td><b>{{ $p->name }}</b></td><td class="num">{{ $n($p->streams) }}</td><td class="num">{{ $rp($p->revenue) }}</td><td class="num">{{ $p->streams > 0 ? $rp($p->revenue / $p->streams * 1000) : '–' }}</td></tr>@empty<tr><td colspan="4" class="muted">{{ __('No data yet') }}</td></tr>@endforelse
            </tbody></table></div></div>
    </section>

    {{-- Insights --}}
    <section class="an-pane" data-pane="insight">
        <p class="an-intro">{{ __('Plain-language notes from your numbers, and what you can do next.') }}</p>
        <div class="an-g2e">
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('What is going well') }}</h2></div></div><div class="an-ins">@include('admin.analytics._insights', ['items' => collect($d['insights'])->where('level', 'good')])</div></div>
            <div class="an-sec"><div class="an-bar"><div><h2>{{ __('Needs attention') }}</h2></div></div><div class="an-ins">@include('admin.analytics._insights', ['items' => collect($d['insights'])->where('level', '!=', 'good')])</div></div>
        </div>
    </section>

    {{-- Publishing --}}
    @if ($d['publishing'])
        @php $pub = $d['publishing']; @endphp
        <section class="an-pane" data-pane="publishing">
            <p class="an-intro">{{ __('Your song-rights submissions.') }}</p>
            <div class="an-g4">
                <div class="an-sec an-kpi" style="--a:#d97706"><span>{{ __('Total submissions') }}</span><strong>{{ $n($pub['total']) }}</strong></div>
                <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('Completed') }}</span><strong>{{ $n($pub['completed']) }}</strong></div>
                <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('In progress') }}</span><strong>{{ $n($pub['inProgress']) }}</strong></div>
                <div class="an-sec an-kpi" style="--a:#4b5563"><span>{{ __('Rejected, expired or cancelled') }}</span><strong>{{ $n($pub['other']) }}</strong></div>
            </div>
        </section>
    @endif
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
                history.replaceState(null, '', location.pathname + location.search + '#' + key);
            }
            tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));
            const start = location.hash.slice(1);
            if (document.querySelector('[data-pane="' + start + '"]')) show(start);
        })();
    </script>
@endpush
