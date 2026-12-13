{{-- Money of the selected period and how it is split. Needs $r, $rp, $delta, $periodLabel. --}}
<h2 class="ov-roy-head">{{ __('Money received: :p', ['p' => $periodLabel]) }}</h2>
<div class="an-g3">
    <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Total money received') }}</span><strong>{{ $rp($r['total']) }}</strong>{!! $delta($r['change']['total']) !!}<small>{{ __('All royalties from every platform, before it is split.') }}</small></div>
    <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('Total artist share') }}</span><strong>{{ $rp($r['user']) }}</strong>{!! $delta($r['change']['user']) !!}<small>{{ __('The part that belongs to artists.') }}</small></div>
    <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('Total SoundFresh share') }}</span><strong>{{ $rp($r['system']) }}</strong>{!! $delta($r['change']['system']) !!}<small>{{ __('The part that belongs to SoundFresh.') }}</small></div>
</div>
