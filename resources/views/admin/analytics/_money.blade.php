<div class="an-g3">
    <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Total revenue') }}</span><strong>{{ $rp($r['total']) }}</strong>{!! $delta($r['change']['total']) !!}</div>
    <div class="an-sec an-kpi" style="--a:#22c55e"><span>{{ __('User revenue') }}</span><strong>{{ $rp($r['user']) }}</strong>{!! $delta($r['change']['user']) !!}</div>
    <div class="an-sec an-kpi" style="--a:#3b82f6"><span>{{ __('System revenue') }}</span><strong>{{ $rp($r['system']) }}</strong>{!! $delta($r['change']['system']) !!}</div>
</div>
