<div class="an-g3">
    <div class="an-sec an-kpi" style="--a:#ed3024"><span>{{ __('Total revenue') }}</span><strong>{{ $rp($r['total']) }}</strong>{!! $delta($r['change']['total']) !!}<small>{{ __('All royalties received from platforms.') }}</small></div>
    <div class="an-sec an-kpi" style="--a:#16a34a"><span>{{ __('User revenue') }}</span><strong>{{ $rp($r['user']) }}</strong>{!! $delta($r['change']['user']) !!}<small>{{ __('The artists\' share.') }}</small></div>
    <div class="an-sec an-kpi" style="--a:#2563eb"><span>{{ __('System revenue') }}</span><strong>{{ $rp($r['system']) }}</strong>{!! $delta($r['change']['system']) !!}<small>{{ __('SoundFresh\'s share.') }}</small></div>
</div>
