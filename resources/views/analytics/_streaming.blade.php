{{-- Platform table with share, growth and per-1,000 earning. Needs $ov, $isAdmin. --}}
@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $dec = fn ($v) => str_replace('.', ',', (string) $v);
@endphp
<div class="an-sec">
    <div class="an-bar"><div><h2>{{ __('Platforms') }}</h2><small>{{ __('Top 8 by streams, growth against the previous period') }}</small></div></div>
    <div class="an-scroll"><table class="an-grid"><thead><tr><th>{{ __('Platform') }}</th><th class="num">{{ __('Streams') }}</th><th class="num" title="{{ __('Included in the streams column') }}">Creation</th><th class="num">{{ __('Share') }}</th><th class="num">{{ $isAdmin ? __('Royalty') : __('Earnings') }}</th><th class="num">{{ __('Per 1,000 streams') }}</th><th class="num">{{ __('Growth') }}</th></tr></thead><tbody>
        @forelse ($ov['platforms'] as $p)
            <tr><td><b>{{ $p['name'] }}</b></td><td class="num">{{ $n($p['streams']) }}</td><td class="num">{{ $p['creations'] ? $n($p['creations']) : '–' }}</td><td class="num">{{ $dec($p['share']) }}%</td><td class="num">{{ $rp($p['revenue']) }}</td><td class="num">{{ $rp($p['per1000']) }}</td>
                <td class="num">@if ($p['growth'] !== null)<span class="{{ $p['growth'] >= 0 ? 'up' : 'down' }}">{{ $p['growth'] >= 0 ? '▲' : '▼' }} {{ $dec(abs($p['growth'])) }}%</span>@else<span class="muted" title="{{ __('No previous period to compare') }}">–</span>@endif</td></tr>
        @empty<tr><td colspan="7" class="muted">{{ __('No data yet') }}</td></tr>@endforelse
    </tbody></table></div>
</div>
<div class="an-sec">
    <div class="an-bar"><div><h2>{{ __('Countries') }}</h2><small>{{ __('Top 8 by streams. City level is not in the reports.') }}</small></div></div>
    <div class="an-rows">@php $cm = max(1, $ov['countries']->max('streams')); @endphp
        @forelse ($ov['countries']->take(8) as $c)<div class="an-row"><span>{{ \App\Helpers\CountryMatcher::name($c['name']) }}</span><span class="t"><i style="width:{{ round($c['streams'] / $cm * 100) }}%"></i></span><span>{{ $n($c['streams']) }} · {{ $dec($c['share']) }}%</span></div>@empty<p class="muted">{{ __('No data yet') }}</p>@endforelse</div>
</div>
