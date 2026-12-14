{{-- Overview shared by the admin and artist Analytics pages. Needs $ov, $insights, $isAdmin, optional $exports. --}}
@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $dec = fn ($v) => str_replace('.', ',', (string) $v);
    $kv = fn ($k, $v) => $k['format'] === 'rp' ? $rp($v) : $n($v);
    $ym = fn ($v) => \Carbon\Carbon::createFromFormat('!Y-m', $v)->locale(app()->getLocale())->isoFormat('MMMM YYYY');
    $cname = function ($code) {
        if (strlen((string) $code) !== 2) return $code;
        try { return \Monarobase\CountryList\CountryListFacade::getOne(strtoupper($code), app()->getLocale() === 'id' ? 'id' : 'en') ?: $code; } catch (\Throwable $e) { return $code; }
    };
    $colors = ['#22c55e', '#ec4899', '#ef4444', '#3b82f6', '#a855f7', '#6b7280'];
    $svg = [
        'streams' => '<path d="M8 5v14l11-7z"/>',
        'revenue' => '<circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M9 15.5c.7.9 1.7 1.3 3 1.3 1.6 0 2.7-.8 2.7-2 0-3-5.4-1.4-5.4-4.3 0-1.1 1-2 2.6-2 1.1 0 2 .4 2.6 1.1M12 6.5v11" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
        'per1000' => '<path d="M5 19L19 5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/><circle cx="7" cy="7" r="2.4"/><circle cx="17" cy="17" r="2.4"/>',
        'releases' => '<path d="M9 18V6l10-2v12" fill="none" stroke="currentColor" stroke-width="2.2"/><circle cx="7" cy="18" r="3"/><circle cx="17" cy="16" r="3"/>',
        'artists' => '<path d="M12 12a4 4 0 100-8 4 4 0 000 8zM4 21c0-4 3.6-7 8-7s8 3 8 7z"/>',
        'listeners' => '<path d="M12 14a3 3 0 003-3V6a3 3 0 10-6 0v5a3 3 0 003 3z"/><path d="M6 11a6 6 0 0012 0M12 17v4" fill="none" stroke="currentColor" stroke-width="2"/>',
    ];
    $tint = ['streams' => 'o', 'revenue' => 'o', 'per1000' => 'o', 'artists' => 'b', 'releases' => 'p', 'listeners' => 'b'];
    $series = fn ($key) => $ov['trend']->map(fn ($t) => $key === 'streams' ? $t['streams'] : ($key === 'revenue' ? $t['revenue'] : ($t['streams'] > 0 ? $t['revenue'] / $t['streams'] * 1000 : 0)))->values();
    $spark = function ($vals) {
        if ($vals->count() < 2) return '';
        $mn = $vals->min(); $mx = max($vals->max(), $mn + 1); $c = $vals->count();
        $pts = $vals->map(fn ($v, $i) => round($i * 100 / ($c - 1), 1).','.round(26 - ($v - $mn) / ($mx - $mn) * 22, 1))->implode(' ');
        return '<svg class="ov-spark" viewBox="0 0 100 28" preserveAspectRatio="none" aria-hidden="true"><polyline points="'.$pts.'" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/></svg>';
    };
    // Trend chart geometry: viewBox 720x340, plot area x 70..700, y 35..290.
    $chart = function (string $metric) use ($ov) {
        $rows = $ov['trend']; $count = max(1, $rows->count());
        $max = max(1, $rows->max($metric), $rows->max('prev'.ucfirst($metric)) ?? 0);
        // Bar chart: each month gets an equal slot; x is the slot centre, w the width of one bar.
        $step = 630 / $count;
        $x = fn ($i) => 70 + $step * ($i + .5);
        $y = fn ($v) => 290 - $v / $max * 255;
        return ['max' => $max, 'x' => $x, 'y' => $y, 'w' => round(min(34, $step * .38), 1)];
    };
    $f = $ov['freshness'];
    $acc = 0; $ring = '';
    foreach ($ov['dist'] as $i => $d) { $ring .= ($ring ? ',' : '').$colors[$i % 6].' '.$acc.'% '.($acc += $d['share']).'%'; }
    $o = $ov['options']; $fl = $ov['filters'];
    $goTabs = $isAdmin ? ['dsp' => 'streaming', 'tracks' => 'catalog', 'geo' => 'streaming'] : ['dsp' => 'revenue', 'tracks' => 'releases', 'geo' => null];
    $expandIcon = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M14 4h6v6M10 20H4v-6M20 4l-7 7M4 20l7-7"/></svg>';
@endphp

@push('css')<link rel="stylesheet" href="{{ asset('build/plugins/vectormap/jquery-jvectormap-2.0.2.css') }}">@endpush

{{-- Filters --}}
<form class="ov-fbar" method="GET" action="{{ request()->url() }}">
    <label class="ov-f ov-f-period"><span>{{ __('Period') }}</span>
        <div class="ov-sel"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
            <select name="range" onchange="this.form.submit()">@foreach (['6' => __('Last 6 months'), '12' => __('Last 12 months'), 'ytd' => __('This year'), 'all' => __('All time')] as $k => $label)<option value="{{ $k }}" @selected($ov['range']['key'] === (string) $k)>{{ $label }}</option>@endforeach</select></div></label>
    <label class="ov-f"><span>{{ __('DSP Platform') }}</span><div class="ov-sel"><select name="platform" onchange="this.form.submit()"><option value="">{{ __('All platforms') }}</option>@foreach ($ov['platformOptions'] as $v)<option value="{{ $v }}" @selected($fl['platform'] === $v)>{{ $v }}</option>@endforeach</select></div></label>
    @if ($isAdmin)
        <label class="ov-f"><span>{{ __('Label') }}</span><div class="ov-sel"><select name="label" onchange="this.form.submit()"><option value="">{{ __('All labels') }}</option>@foreach ($o['label'] as $v)<option value="{{ $v }}" @selected($fl['label'] === $v)>{{ $v }}</option>@endforeach</select></div></label>
        <label class="ov-f"><span>{{ __('Artist') }}</span><div class="ov-sel"><select name="artist" onchange="this.form.submit()"><option value="">{{ __('All artists') }}</option>@foreach ($o['artist'] as $v)<option value="{{ $v }}" @selected($fl['artist'] === $v)>{{ $v }}</option>@endforeach</select></div></label>
    @endif
    <label class="ov-f"><span>{{ __('Release type') }}</span><div class="ov-sel"><select name="type" onchange="this.form.submit()"><option value="">{{ __('All types') }}</option>@foreach ($o['type'] as $v)<option value="{{ $v }}" @selected($fl['type'] === $v)>{{ ucfirst($v) }}</option>@endforeach</select></div></label>
    <label class="ov-f"><span>{{ __('Country') }}</span><div class="ov-sel"><select name="country" onchange="this.form.submit()"><option value="">{{ __('All countries') }}</option>@foreach ($o['country'] as $v)<option value="{{ $v }}" @selected($fl['country'] === $v)>{{ $cname($v) }}</option>@endforeach</select></div></label>
    <a class="ov-reset" href="{{ request()->url() }}" title="{{ __('Reset') }}" aria-label="{{ __('Reset') }}"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M20 12a8 8 0 11-2.6-5.9M20 4v5h-5"/></svg></a>
</form>

@if ($ov['hasData'])
    <div class="ov-fresh {{ $f['delayed'] ? 'is-late' : '' }}">
        <span class="ov-dot"></span>
        <span>{{ __('Reporting data through :m', ['m' => $ym($f['through'])]) }}@if ($f['lastImport']) · {{ __('Last report imported :d', ['d' => \Carbon\Carbon::parse($f['lastImport'])->locale(app()->getLocale())->isoFormat('D MMM YYYY')]) }}@endif</span>
        @if ($f['delayed'])<b>{{ __('Reports look delayed') }}</b>@endif
        <small class="muted">{{ __('Reports arrive monthly; there is no real-time or daily data.') }}</small>
    </div>
@endif

{{-- KPI cards --}}
<div class="ov-kpis">
    @foreach ($ov['kpis'] as $k)
        <div class="an-sec ov-kpi t-{{ $tint[$k['key']] ?? 'o' }} {{ $k['value'] === null ? 'is-off' : '' }}" title="{{ $k['hint'] }}">
            <i class="ov-ic"><svg viewBox="0 0 24 24" width="26" height="26" fill="currentColor" aria-hidden="true">{!! $svg[$k['key']] ?? '' !!}</svg></i>
            <div class="ov-kb">
                <span class="ov-kl">{{ $k['label'] }}</span>
                @if ($k['value'] === null)
                    <strong class="ov-na">–</strong><span class="ov-tag">{{ __('Data not provided by source') }}</span>
                @else
                    <strong>{{ $kv($k, $k['value']) }}</strong>
                    @if ($k['change'] !== null)<span class="ov-d {{ $k['change'] >= 0 ? 'up' : 'down' }}">{{ $k['change'] >= 0 ? '↑ +' : '↓ -' }}{{ $dec(abs($k['change'])) }}% <small>{{ __('vs previous period') }}</small></span>@else<small class="ov-ks">{{ $k['hint'] }}</small>@endif
                @endif
            </div>
            @if (in_array($k['key'], ['streams', 'revenue', 'per1000'], true)){!! $spark($series($k['key'])) !!}@endif
        </div>
    @endforeach
</div>

{{-- Trend / DSP / Insights --}}
<div class="ov-r2">
    <div class="an-sec ov-trendbox">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M4 20V10h3v10zM10.5 20V4h3v16zM17 20v-7h3v7z"/></svg></i><h2>{{ __('Streaming trend') }}</h2></div>
            <div class="ov-bar-r"><div class="ov-seg" role="tablist"><button type="button" class="is-on" data-ov="streams">{{ __('Streams') }}</button><button type="button" disabled title="{{ __('Data not provided by source') }}">{{ __('Listeners') }}</button><button type="button" data-ov="revenue">{{ $isAdmin ? __('Royalty') : __('Earnings') }}</button></div>
                <button type="button" class="ov-x" data-expand aria-label="{{ __('Expand') }}" title="{{ __('Expand') }}">{!! $expandIcon !!}</button></div></div>
        @if ($ov['trend']->isEmpty())
            <p class="muted">{{ __('No data yet') }}</p>
        @else
            @foreach (['streams', 'revenue'] as $metric)
                @php $c = $chart($metric); $lastIdx = $ov['trend']->count() - 1; $lt = $ov['trend']->last(); @endphp
                <div class="ov-plot" data-plot="{{ $metric }}" @if (!$loop->first) hidden @endif>
                    <svg viewBox="0 0 720 340" role="img" aria-label="{{ __('Streaming trend') }}">
                        @foreach ([0, .25, .5, .75, 1] as $g)
                            <line x1="62" x2="712" y1="{{ round(290 - $g * 255) }}" y2="{{ round(290 - $g * 255) }}" stroke="currentColor" stroke-opacity=".1"/>
                            <text x="54" y="{{ round(290 - $g * 255) + 4 }}" text-anchor="end" fill="currentColor" fill-opacity=".65" font-size="12">{{ $n($c['max'] * $g) }}</text>
                        @endforeach
                        @foreach ($ov['trend'] as $i => $r)
                            @php $cx = $c['x']($i); $before = $r['prev'.ucfirst($metric)]; $money = fn ($v) => $metric === 'revenue' ? $rp($v) : $n($v); @endphp
                            <text x="{{ round($cx) }}" y="318" text-anchor="middle" fill="currentColor" fill-opacity=".7" font-size="12">{{ $r['label'] }}</text>
                            {{-- Previous period (grey) left of this period (orange); without one, the bar sits in the middle. --}}
                            @if ($before !== null)<rect x="{{ round($cx - $c['w'], 1) }}" y="{{ round($c['y']($before), 1) }}" width="{{ $c['w'] }}" height="{{ round(290 - $c['y']($before), 1) }}" rx="3" fill="currentColor" fill-opacity=".28"><title>{{ $r['label'] }} ({{ __('Previous period') }}): {{ $money($before) }}</title></rect>@endif
                            <rect x="{{ round($before !== null ? $cx : $cx - $c['w'] / 2, 1) }}" y="{{ round($c['y']($r[$metric]), 1) }}" width="{{ $c['w'] }}" height="{{ round(290 - $c['y']($r[$metric]), 1) }}" rx="3" fill="#FF9629"><title>{{ $r['label'] }}: {{ $money($r[$metric]) }}</title></rect>
                        @endforeach
                        @if ($lt)
                            @php $tx = max(70, round($c['x']($lastIdx) - $c['w']) - 196); $ty = max(2, round($c['y']($lt[$metric])) - 30); $pv = $lt['prev'.ucfirst($metric)]; $dl = $pv > 0 ? round(($lt[$metric] - $pv) / $pv * 100, 1) : null; @endphp
                            <g class="ov-tip"><rect x="{{ $tx }}" y="{{ $ty }}" width="188" height="{{ $dl !== null ? 58 : 42 }}" rx="10"/><text x="{{ $tx + 12 }}" y="{{ $ty + 18 }}" font-size="11" class="m">{{ $lt['label'] }}</text><text x="{{ $tx + 12 }}" y="{{ $ty + 36 }}" font-size="14" font-weight="800">{{ $metric === 'revenue' ? $rp($lt[$metric]) : $n($lt[$metric]).' '.__('Streams') }}</text>@if ($dl !== null)<text x="{{ $tx + 12 }}" y="{{ $ty + 52 }}" font-size="12" font-weight="700" fill="{{ $dl >= 0 ? '#22c55e' : '#ef4444' }}">{{ $dl >= 0 ? '↑ +' : '↓ -' }}{{ $dec(abs($dl)) }}%</text>@endif</g>
                        @endif
                    </svg>
                </div>
            @endforeach
            <div class="ov-legend"><span><i style="background:#FF9629"></i>{{ __('This period') }} ({{ $n($ov['streams']) }} {{ __('Streams') }})</span>@if ($ov['range']['prevFrom'])<span><i style="background:currentColor;opacity:.28"></i>{{ __('Previous period') }} ({{ $n($ov['prevStreams']) }} {{ __('Streams') }})</span>@else<span class="muted">{{ __('No previous period to compare') }}</span>@endif</div>
        @endif
    </div>

    <div class="an-sec">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="8"/><path d="M12 4v8l6 4"/></svg></i><h2>{{ __('DSP distribution') }}</h2></div>
            @if ($goTabs['dsp'])<button type="button" class="ov-x" data-go="{{ $goTabs['dsp'] }}" aria-label="{{ __('Details') }}" title="{{ __('Details') }}">›</button>@endif</div>
        @if ($ov['dist']->isEmpty())<p class="muted">{{ __('No data yet') }}</p>@else
            <div class="ov-donut"><div class="ov-ring" style="background:conic-gradient({{ $ring }})" role="img" aria-label="{{ __('DSP distribution') }}"><div><strong>{{ $n($ov['dist']->sum('streams')) }}</strong><small>{{ __('Streams') }}</small></div></div>
                <div class="ov-ls">@foreach ($ov['dist'] as $i => $d)<div><i style="background:{{ $colors[$i % 6] }}">{{ mb_strtoupper(mb_substr($d['name'], 0, 1)) }}</i><span>{{ $d['name'] }}</span><b>{{ $dec($d['share']) }}%</b></div>@endforeach</div></div>
        @endif
    </div>

    <div class="an-sec">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M12 2l2.4 6.6L21 9l-5.2 4.3L17.5 20 12 16.4 6.5 20l1.7-6.7L3 9l6.6-.4z"/></svg></i><h2>{{ __('Insights') }}</h2></div><span class="ov-tag ov-tag-b" title="{{ __('Calculated from the data, not by AI') }}">{{ __('Rule-based') }}</span></div>
        <div class="ov-ins">
            @forelse (collect($insights)->take(4) as $i)
                <div class="ov-in l-{{ $i['level'] }}"><i>{{ ['good' => '▲', 'warn' => '!', 'info' => 'i'][$i['level']] ?? 'i' }}</i><div><strong>{{ $i['title'] }}</strong><p>{{ $i['text'] }}@if (!empty($i['evidence'])) <small>· {{ $i['evidence'] }}</small>@endif</p></div></div>
            @empty<p class="muted">{{ __('No data yet') }}</p>@endforelse
        </div>
    </div>
</div>

{{-- Top tracks / Geographic --}}
<div class="ov-r3">
    <div class="an-sec">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M4 20V10h3v10zM10.5 20V4h3v16zM17 20v-7h3v7z"/></svg></i><h2>{{ __('Top tracks') }}</h2></div>
            <div class="ov-bar-r"><div class="ov-seg" role="tablist"><button type="button" class="is-on" data-tt="streams">{{ __('Streams') }}</button><button type="button" data-tt="revenue">{{ $isAdmin ? __('Royalty') : __('Earnings') }}</button><button type="button" data-tt="growth">{{ __('Growth') }}</button></div>
                @if ($goTabs['tracks'])<button type="button" class="ov-x" data-go="{{ $goTabs['tracks'] }}" aria-label="{{ __('Details') }}" title="{{ __('Details') }}">›</button>@endif</div></div>
        <div class="ov-tt-h"><span>#</span><span>{{ __('Track') }} / {{ __('Artist') }}</span><span class="num">{{ __('Streams') }}</span><span class="num">{{ $isAdmin ? __('Royalty') : __('Earnings') }}</span><span class="num">{{ __('Growth') }}</span></div>
        <div class="ov-tt" id="ov-tt">
            @forelse ($ov['tracks'] as $t)
                <div class="ov-tr" data-streams="{{ (int) $t->streams }}" data-revenue="{{ (float) $t->revenue }}" data-growth="{{ $t->growth ?? -999999 }}">
                    <em class="ov-rk">{{ $loop->iteration }}</em>
                    <div class="ov-tn"><i class="ov-av a{{ $loop->index % 5 }}">{{ mb_strtoupper(mb_substr($t->name, 0, 1)) }}</i><div><b>{{ $t->name }}</b>@if ($t->artist)<small>{{ $t->artist }}</small>@endif</div></div>
                    <span class="num">{{ $n($t->streams) }}</span>
                    <span class="num">{{ $rp($t->revenue) }}</span>
                    <span class="num">@if ($t->growth !== null)<span class="ov-chip {{ $t->growth >= 0 ? 'up' : 'down' }}">{{ $t->growth >= 0 ? '↑ +' : '↓ -' }}{{ $dec(abs($t->growth)) }}%</span>@else<span class="muted" title="{{ __('No previous period to compare') }}">–</span>@endif</span>
                </div>
            @empty<p class="muted">{{ __('No data yet') }}</p>@endforelse
        </div>
    </div>
    <div class="an-sec">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg></i><h2>{{ __('Geographic insights') }}</h2></div>
            @if ($goTabs['geo'])<button type="button" class="ov-x" data-go="{{ $goTabs['geo'] }}" aria-label="{{ __('Details') }}" title="{{ __('Details') }}">›</button>@endif</div>
        @php $top5 = $ov['countries']->take(5); $rest = max(0, (int) $ov['streams'] - (int) $top5->sum('streams')); @endphp
        <div class="ov-geo2">
            <div id="ov-map" class="ov-map" role="img" aria-label="{{ __('Geographic insights') }}"></div>
            <div class="ov-ctry">
                <b class="ov-ch">{{ __('Top countries') }} ({{ __('Streams') }})</b>
                @forelse ($top5 as $c)
                    <div><i class="ov-cc" style="background:{{ ['#ef4444', '#3b82f6', '#6366f1', '#f97316', '#22c55e'][$loop->index % 5] }}">{{ strtoupper(strlen($c['name']) === 2 ? $c['name'] : mb_substr($c['name'], 0, 2)) }}</i><span>{{ $cname($c['name']) }}</span><b>{{ $n($c['streams']) }}</b><em>{{ $dec(round($c['streams'] / max(1, $ov['streams']) * 100, 1)) }}%</em></div>
                @empty<p class="muted">{{ __('No data yet') }}</p>@endforelse
                @if ($top5->isNotEmpty() && $rest > 0)<div><i class="ov-cc" style="background:#6b7280">…</i><span>{{ __('Others') }}</span><b>{{ $n($rest) }}</b><em>{{ $dec(round($rest / max(1, $ov['streams']) * 100, 1)) }}%</em></div>@endif
            </div>
        </div>
    </div>
</div>

{{-- Audience / Artist / Release / Reports --}}
<div class="ov-r4">
    <div class="an-sec">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M9 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7zM2 20c0-3.3 3.1-6 7-6s7 2.7 7 6zM17 11a3 3 0 100-6 3 3 0 000 6zM18 14c2.6.3 4 2 4 4.5V20h-4z"/></svg></i><h2>{{ __('Audience insights') }}</h2></div><span class="ov-tag">{{ __('Needs new data') }}</span></div>
        <p class="muted">{{ __('Listeners, age, gender and retention are not in the royalty reports, so they are not shown. They appear here if a source starts providing them.') }}</p>
    </div>
    <div class="an-sec">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M7 4h10v3a5 5 0 01-4 4.9V15h3v3H8v-3h3v-3.1A5 5 0 017 7z"/></svg></i><h2>{{ __('Artist performance') }}</h2></div></div>
        <small class="muted">{{ __('Top artist by streams') }}</small>
        @if ($ov['topArtist'])
            <div class="ov-ta"><i class="ov-av a0">{{ mb_strtoupper(mb_substr($ov['topArtist']['name'], 0, 1)) }}</i><div><b>{{ $ov['topArtist']['name'] }}</b><small>{{ $n($ov['topArtist']['streams']) }} {{ __('Streams') }}</small></div>
                @if ($ov['topArtist']['growth'] !== null)<span class="ov-chip {{ $ov['topArtist']['growth'] >= 0 ? 'up' : 'down' }}">{{ $ov['topArtist']['growth'] >= 0 ? '↑ +' : '↓ -' }}{{ $dec(abs($ov['topArtist']['growth'])) }}%</span>@endif</div>
        @else<p class="muted">{{ __('No data yet') }}</p>@endif
    </div>
    <div class="an-sec">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3.5"/></svg></i><h2>{{ __('Release performance') }}</h2></div></div>
        <div class="ov-bars">@forelse ($ov['types'] as $t)<div><span>{{ ucfirst($t['name']) }}</span><span class="t"><i style="width:{{ $t['share'] }}%"></i></span><b>{{ $t['share'] }}%</b></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div>
    </div>
    <div class="an-sec">
        <div class="an-bar"><div class="ov-ttl"><i class="ov-pi"><svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M6 3h9l4 4v14H6z"/></svg></i><h2>{{ __('Reports') }}</h2></div></div>
        <div class="ov-rep"><small class="muted">{{ __('Download what is shown here, with the same period and platform.') }}</small>
            <div class="ov-dl"><a class="an-btn" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}">CSV</a><a class="an-btn" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}">XLSX</a><a class="an-btn" href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}">PDF</a></div></div>
    </div>
</div>

@if (!empty($exports) && count($exports))
    <div class="an-sec">
        <div class="an-bar"><div><h2>{{ __('Download history') }}</h2><small>{{ __('Your last downloads. Files are not stored; download again to get fresh numbers.') }}</small></div></div>
        <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Date') }}</th><th>{{ __('File') }}</th><th>{{ __('Period') }}</th><th>{{ __('Platform') }}</th></tr></thead><tbody>
            @foreach ($exports as $x)<tr><td>{{ \Carbon\Carbon::parse($x->created_at)->locale(app()->getLocale())->isoFormat('D MMM YYYY HH:mm') }}</td><td>{{ $x->filename }}</td><td>{{ $x->range_key }}</td><td>{{ $x->platform ?: __('All platforms') }}</td></tr>@endforeach
        </tbody></table></div>
    </div>
@endif

@php $mapData = $ov['countries']->filter(fn ($c) => strlen($c['name']) === 2)->mapWithKeys(fn ($c) => [strtoupper($c['name']) => $c['streams']])->all(); @endphp
@push('script')
<script src="{{ asset('build/plugins/vectormap/jquery-jvectormap-2.0.2.min.js') }}"></script>
<script src="{{ asset('build/plugins/vectormap/jquery-jvectormap-world-mill-en.js') }}"></script>
<script>
    (function () {
        var dark = document.documentElement.getAttribute('data-bs-theme') !== 'light', data = @json($mapData);
        if (window.jQuery && jQuery.fn.vectorMap && document.getElementById('ov-map')) {
            jQuery('#ov-map').vectorMap({
                map: 'world_mill_en', backgroundColor: 'transparent', zoomOnScroll: false, zoomButtons: false, panOnDrag: false,
                regionStyle: { initial: { fill: dark ? '#2b2d33' : '#e3e6eb', stroke: dark ? '#15171C' : '#fff', 'stroke-width': .5 }, hover: { 'fill-opacity': .8 } },
                series: { regions: [{ values: data, scale: dark ? ['#8a3b0f', '#FF9629'] : ['#fdba74', '#ea580c'], normalizeFunction: 'polynomial' }] },
                onRegionTipShow: function (e, el, code) { if (data[code]) el.html(el.html() + ' – ' + data[code].toLocaleString('id-ID') + ' streams'); }
            });
        }
        document.querySelectorAll('[data-ov]').forEach(function (b) {
            b.addEventListener('click', function () {
                document.querySelectorAll('[data-ov]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
                document.querySelectorAll('[data-plot]').forEach(function (p) { p.hidden = p.dataset.plot !== b.dataset.ov; });
            });
        });
        document.querySelectorAll('[data-tt]').forEach(function (b) {
            b.addEventListener('click', function () {
                document.querySelectorAll('[data-tt]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
                var box = document.getElementById('ov-tt'), k = b.dataset.tt;
                Array.prototype.slice.call(box.children).sort(function (a, c) { return parseFloat(c.dataset[k]) - parseFloat(a.dataset[k]); }).forEach(function (r) { box.appendChild(r); });
            });
        });
        document.querySelectorAll('[data-go]').forEach(function (b) {
            b.addEventListener('click', function () { var t = document.querySelector('.an-tabs [data-tab="' + b.dataset.go + '"]'); if (t) { t.click(); t.scrollIntoView({ block: 'center' }); } });
        });
        var ex = document.querySelector('[data-expand]');
        if (ex) ex.addEventListener('click', function () { document.querySelector('.ov-trendbox').classList.toggle('is-wide'); });
    })();
</script>
@endpush
