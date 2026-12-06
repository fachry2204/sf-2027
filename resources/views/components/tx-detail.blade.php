{{-- Shared layout for settlement and transaction detail. $doc carries profile, status, slip and tax_invoice. --}}
@props(['doc', 'rows', 'subtotal', 'carried', 'tax', 'total', 'canUpload' => false, 'carriedFrom' => collect()])
@php
    $profile = $doc->profile;
    $name = $profile->fullname;
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $multi = isset($rows->first()['gross']); // settlement rows carry gross and aggregator share; transaction rows only the amount
    $statusMap = ['pending' => ['pend', 'Pending'], 'carried_over' => ['carry', 'Carried Over'], 'transferred' => ['ok', 'Transferred'], 'completed' => ['ok', 'Completed']];
    [$chipClass, $chipLabel] = $statusMap[$doc->status] ?? ['plain', ucfirst($doc->status)];
    $mergedInto = null;
    if ($doc->status === 'carried_over' && $doc->skip_carryover_check) { // already absorbed into a later settlement
        [$chipClass, $chipLabel] = ['plain', 'Merged'];
        $mergedInto = \App\Models\Settlement\Settlement::mergedDestinations([$doc])[$doc->id] ?? null;
    }
    $docs = [
        ['key' => 'slip', 'label' => __('Transaction Slip'), 'has' => (bool) $doc->slip, 'url' => $doc->slip ? $doc->slip_url : null, 'upload' => 'upload-slip'],
        ['key' => 'tax', 'label' => __('Tax Receipt'), 'has' => (bool) $doc->tax_invoice, 'url' => $doc->tax_invoice ? $doc->tax_invoice_url : null, 'upload' => 'upload-tax'],
    ];
@endphp
<link href="{{ URL::asset('css/sf-transaction.css') }}?v={{ filemtime(public_path('css/sf-transaction.css')) }}" rel="stylesheet" />
<div class="tx">
    <div class="tx-main">
        <div class="tx-panel tx-who">
            <div><span class="tx-av">{{ mb_strtoupper(mb_substr($name ?: '?', 0, 1)) }}</span><div><strong>{{ $name }}</strong><small>{{ __('Payment recipient') }}</small></div></div>
            <span><span class="tx-chip tx-chip--{{ $chipClass }}">{{ __($chipLabel) }}</span>@if ($mergedInto)<small class="ms-2">&rarr; {{ $mergedInto['label'] }}@if ($mergedInto['status'] !== 'carried_over') · {{ __($statusMap[$mergedInto['status']][1] ?? ucfirst($mergedInto['status'])) }}@endif</small>@endif</span>
        </div>

        <div class="tx-panel tx-sum">
            <div><small>{{ __('Grand Total Revenue') }}</small><strong>Rp {{ $fmt($total) }}</strong></div>
            <small>{{ __('Total Revenue') }} {{ $fmt($subtotal) }} · {{ __('PPh 21') }} {{ $fmt($tax) }}</small>
        </div>

        <div class="tx-panel tx-flush">
            <h2>{{ __('Revenue Breakdown') }}</h2>
            <div class="tx-scroll">
                <table class="tx-grid">
                    <thead><tr>
                        <th>{{ __('Period') }}</th>
                        @if ($multi)
                            <th class="tx-n">{{ __('Total Revenue') }}</th>
                            <th class="tx-n">{{ __('Aggregator Share (column)') }}</th>
                        @endif
                        <th class="tx-n">{{ __('Received') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                @if ($multi)
                                    <td class="tx-n">{{ $fmt($row['gross']) }}</td>
                                    <td class="tx-n">{{ $fmt($row['aggregator']) }}</td>
                                @endif
                                <td class="tx-n">{{ $fmt($row['amount']) }}</td>
                            </tr>
                        @endforeach
                        <tr class="tx-total"><td class="tx-n" colspan="{{ $multi ? 3 : 1 }}">{{ __('Total Revenue') }}</td><td class="tx-n">{{ $fmt($subtotal) }}</td></tr>
                        <tr class="tx-total"><td class="tx-n" colspan="{{ $multi ? 3 : 1 }}">{{ __('Carried Over') }}@foreach ($carriedFrom as $quarter => $amount)<small class="d-block">{{ __('From') }} {{ $quarter }} · {{ $fmt($amount) }}</small>@endforeach</td><td class="tx-n">{{ $fmt($carried) }}</td></tr>
                        <tr class="tx-total"><td class="tx-n" colspan="{{ $multi ? 3 : 1 }}">{{ __('PPh 21') }}</td><td class="tx-n {{ $tax < 0 ? 'tx-neg' : '' }}">{{ $fmt($tax) }}</td></tr>
                        <tr class="tx-total tx-total--last"><td class="tx-n" colspan="{{ $multi ? 3 : 1 }}">{{ __('Grand Total Revenue') }}</td><td class="tx-n">{{ $fmt($total) }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tx-side">
        <div class="tx-panel">
            <h2>{{ __('Destination account') }}</h2>
            <dl>
                <div><dt>{{ __('Bank Name') }}</dt><dd>{{ $profile->bankname }}</dd></div>
                <div><dt>{{ __('Account Name') }}</dt><dd>{{ $profile->accountname }}</dd></div>
                <div><dt>{{ __('Account Number') }}</dt><dd class="tx-acc"><span id="tx-account">{{ $profile->accountnumber }}</span><button type="button" class="tx-button" id="tx-copy" data-done="{{ __('Copied') }}">{{ __('Copy') }}</button></dd></div>
            </dl>
        </div>

        <div class="tx-panel">
            <h2>{{ __('Documents') }}</h2>
            @foreach ($docs as $d)
                <div class="tx-doc">
                    <div><b>{{ $d['label'] }}</b><span class="tx-state {{ $d['has'] ? 'tx-state--have' : '' }}">{{ $d['has'] ? __('Uploaded') : __('Not uploaded yet') }}</span></div>
                    <div class="tx-gap">
                        @if ($d['has'])
                            <a class="tx-button" href="{{ $d['url'] }}" target="_blank" rel="noopener">{{ __('Download') }}</a>
                        @endif
                        @if ($canUpload)
                            <a href="#" id="{{ $d['upload'] }}" class="tx-button {{ $d['has'] ? '' : 'tx-button--main' }}">{{ $d['has'] ? __('Replace') : __('Upload') }}</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
<script>
    document.getElementById('tx-copy')?.addEventListener('click', function () {
        const btn = this, text = document.getElementById('tx-account').textContent.trim();
        const done = () => { const old = btn.textContent; btn.textContent = btn.dataset.done; setTimeout(() => btn.textContent = old, 1500); };
        const legacy = () => { const t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); const ok = document.execCommand('copy'); t.remove(); if (ok) done(); };
        if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done, legacy); return; }
        legacy();
    });
</script>
