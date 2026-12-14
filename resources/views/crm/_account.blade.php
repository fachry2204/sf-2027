{{-- Releases, contracts and settlements of one artist or label. Read only. --}}
@php
    $statusColors = config('release-status');
    $releases = $profile->releases()->latest('id')->limit($limit)->get();
    $contracts = $profile->contracts()->latest('id')->limit($limit)->get();
    $settlements = $profile->id ? \App\Models\Settlement\Settlement::where('profileid', $profile->id)->orderByDesc('year')->orderByDesc('quarter')->orderByDesc('id')->limit($limit)->get() : collect();
    $payState = ['pending' => ['Menunggu transfer', '#eab308'], 'transferred' => ['Ditransfer', '#22c55e'], 'carried_over' => ['Dibawa ke periode berikutnya', '#64748b'], 'cancelled' => ['Cancelled', '#ef4444']];
@endphp
<div class="cs-sec">
    <h3>{{ __('Latest releases') }}</h3>
    @forelse ($releases as $r)
        @php [$sLabel, $sColor] = $statusColors[$r->status] ?? [ucfirst((string) $r->status), '#4b5563']; @endphp
        <{{ Gate::check('view-releases') ? 'a href='.route('admin.releases.show', $r->id) : 'div' }} class="cs-rel">
            <span class="material-icons-outlined" aria-hidden="true">music_note</span>
            <span><b>{{ $r->title }}</b>@if ($r->upc)<small>UPC: {{ $r->upc }}</small>@endif</span>
            <span class="cs-pill" style="--p:{{ $sColor }}">{{ __($sLabel) }}</span>
        </{{ Gate::check('view-releases') ? 'a' : 'div' }}>
    @empty
        <p class="cs-none">{{ __('No releases yet.') }}</p>
    @endforelse
</div>
<div class="cs-sec">
    <h3>{{ __('Contracts') }}</h3>
    @forelse ($contracts as $k)
        <div class="cs-kv"><span>{{ ucfirst($k->type) }} {{ $k->year }}</span><small>{{ $k->docnum }}</small></div>
    @empty
        <p class="cs-none">{{ __('No contracts yet.') }}</p>
    @endforelse
</div>
<div class="cs-sec">
    <h3>Settlement</h3>
    @forelse ($settlements as $s)
        @php [$pLabel, $pColor] = $payState[$s->status] ?? [$s->status, '#64748b']; @endphp
        <div class="cs-kv">
            <span>Q{{ $s->quarter }} {{ $s->year }} · {{ ucfirst($s->type) }}<br><b>Rp{{ number_format((float) $s->total, 0, ',', '.') }}</b></span>
            <span class="cs-pill" style="--p:{{ $pColor }}">{{ __($pLabel) }}</span>
        </div>
    @empty
        <p class="cs-none">{{ __('No settlements yet.') }}</p>
    @endforelse
</div>
