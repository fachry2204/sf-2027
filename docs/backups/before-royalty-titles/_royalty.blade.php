{{-- Reported / paid / outstanding royalty. Needs $ov. --}}
@php $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.'); $ry = $ov['royalty']; @endphp
<div class="ov-roy">
    <div class="an-sec ov-kpi" title="{{ __('Royalty counted in the reports for the selected period.') }}"><i class="ov-ic">Rp</i><div class="ov-kb"><span class="ov-kl">{{ __('Royalty reported') }}</span><strong>{{ $rp($ry['reported']) }}</strong><small class="ov-ks">{{ __('Selected period, from reports') }}</small></div></div>
    <div class="an-sec ov-kpi" title="{{ __('Settlements already transferred, after tax. All time.') }}"><i class="ov-ic">✓</i><div class="ov-kb"><span class="ov-kl">{{ __('Royalty paid') }}</span><strong>{{ $rp($ry['paid']) }}</strong><small class="ov-ks">{{ __('Transferred, after tax, all time') }}</small></div></div>
    <div class="an-sec ov-kpi" title="{{ __('Settlements that are pending or carried over, after tax. All time.') }}"><i class="ov-ic">…</i><div class="ov-kb"><span class="ov-kl">{{ __('Outstanding') }}</span><strong>{{ $rp($ry['outstanding']) }}</strong><small class="ov-ks">{{ __('Pending or carried over, all time') }}</small></div></div>
</div>
<p class="muted ov-note">{{ __('Reported, paid and outstanding are different numbers: payouts follow quarterly settlements, so they will not match the period total.') }}</p>
