{{-- Money already transferred and still waiting. Admin period totals are in admin.analytics._money. Needs $ov; $isAdmin for the admin wording. --}}
@php $rp = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.'); $ry = $ov['royalty']; $admin = $isAdmin ?? false; @endphp
<h2 class="ov-roy-head">{{ $admin ? __('Payments to artists') : __('Your royalty') }}</h2>
<div class="ov-roy @if ($admin) is-two @endif">
    @unless ($admin)
        <div class="an-sec ov-kpi"><i class="ov-ic">Rp</i><div class="ov-kb"><span class="ov-kl">{{ __('Your earnings in this period') }}</span><strong>{{ $rp($ry['reported']) }}</strong><small class="ov-ks">{{ __('Your share from the reports, follows the period filter') }}</small></div></div>
    @endunless
    <div class="an-sec ov-kpi"><i class="ov-ic">✓</i><div class="ov-kb"><span class="ov-kl">{{ $admin ? __('Already transferred to artists') : __('Already transferred to you') }}</span><strong>{{ $rp($ry['paid']) }}</strong><small class="ov-ks">{{ __('Since the beginning, after tax. Not affected by the period filter') }}</small></div></div>
    <div class="an-sec ov-kpi"><i class="ov-ic">…</i><div class="ov-kb"><span class="ov-kl">{{ $admin ? __('Not yet transferred to artists') : __('Not yet transferred to you') }}</span><strong>{{ $rp($ry['outstanding']) }}</strong><small class="ov-ks">{{ __('Current balance: waiting for transfer or carried to the next quarter') }}</small></div></div>
</div>
<p class="muted ov-note">{{ __('Do not add these to the period totals: transfers are made per quarter and cover all time.') }}</p>
