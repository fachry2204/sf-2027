@extends('layouts.app')
@section('title')
{{ __('Detail settlement') }}
@endsection

@php
    $money = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $rate = fn ($v) => rtrim(rtrim(number_format(abs((float) $v), 3, ',', ''), '0'), ',');
    $mask = fn ($v) => $v ? str_repeat('•', max(0, strlen($v) - 4)).substr($v, -4) : '—';
    $s = $settlement;
    $revenue = $s->items->where('type', 'revenue');
    $carried = $s->items->where('type', 'carried_over');
    $profile = $s->profile;
    $npwp = $profile?->npwppersonal_num ?: $profile?->npwpcompany_num;
    $proof = $s->slip;
    $proofUrl = $s->slip_url;
    $state = match ($s->status) { 'transferred' => ['is-ok', '', 'Ditransfer'], 'pending' => ['is-wait', 'is-wait', 'Diproses'], default => ['is-carry', 'is-carry', 'Dibawa ke periode berikutnya'] };
    $two = $s->status === 'pending' ? 'is-now' : ($s->status === 'transferred' ? 'is-done' : '');
@endphp

@section('content')
<div class="st">
    <div><a class="st-back" href="{{ route('settlements.index') }}">← {{ __('My Transactions') }}</a></div>

    <div class="st-sec st-hero {{ $state[1] }}">
        <div>
            <h2>Settlement Q{{ $s->quarter }} {{ $s->year }}</h2>
            <p class="muted">{{ __('Rincian pembayaran royalti Anda.') }}</p>
            <p style="margin-top:10px"><span class="st-pill {{ $state[0] }}">{{ __($state[2]) }}</span></p>
        </div>
        <div class="st-big"><small>{{ __('Total diterima') }}</small><strong>{{ $money($s->total) }}</strong><small>{{ __('After tax') }}</small></div>
    </div>

    <div class="st-sec">
        <div class="st-flow">
            <div class="st-stp is-done"><i>✓</i><b>{{ __('Perhitungan selesai') }}</b><span>{{ __('Laporan telah diverifikasi') }}</span></div>
            <div class="st-stp {{ $two }}"><i>{{ $two === 'is-done' ? '✓' : '2' }}</i><b>{{ __('Menunggu transfer') }}</b><span>{{ __('Proses ke rekening Anda') }}</span></div>
            <div class="st-stp {{ $s->status === 'transferred' ? 'is-done' : '' }}"><i>{{ $s->status === 'transferred' ? '✓' : '3' }}</i><b>{{ __('Selesai') }}</b><span>{{ __('Dana telah ditransfer') }}</span></div>
        </div>
    </div>

    <div class="st-g2">
        <div class="st-sec">
            <div class="st-bar"><div><h2>Rincian pendapatan</h2><small>{{ __('Nilai royalty yang membentuk settlement ini.') }}</small></div></div>
            @php $n = fn ($v) => number_format((float) $v, 0, ',', '.'); @endphp
            <div class="st-scroll"><table class="st-grid"><thead><tr><th>Periode</th><th class="num">Total Pendapatan</th><th class="num">Share Aggregator</th><th class="num">Yang Diterima</th></tr></thead><tbody>
                @foreach ($revenue as $item)
                    <tr><td>{{ $item->description ?: 'Royalti distribusi' }}</td><td class="num">{{ $n($item->gross ?: $item->amount) }}</td><td class="num">{{ $n($item->aggregator) }}</td><td class="num">{{ $n($item->amount) }}</td></tr>
                @endforeach
                @if ($revenue->isEmpty())
                    <tr><td colspan="4" class="st-empty">{{ __('Tidak ada item royalty.') }}</td></tr>
                @endif
            </tbody><tfoot>
                <tr><td colspan="3" class="lbl">Total Pendapatan</td><td class="num">{{ $n($revenue->sum('amount')) }}</td></tr>
                <tr><td colspan="3" class="lbl">Dibawa ke Periode Berikut</td><td class="num">{{ $n($carried->sum('amount')) }}</td></tr>
                @if ((float) $s->tax != 0)<tr class="is-tax"><td colspan="3" class="lbl">PPh 21 <small>({{ $rate($s->taxrate) }}%)</small></td><td class="num">{{ ((float) $s->tax < 0 ? '-' : '').$n(abs($s->tax)) }}</td></tr>@endif
                @if ((float) $s->tax2 != 0)<tr class="is-tax"><td colspan="3" class="lbl">{{ __('Other tax (:rate%)', ['rate' => $rate($s->taxrate2)]) }}</td><td class="num">{{ ((float) $s->tax2 < 0 ? '-' : '').$n(abs($s->tax2)) }}</td></tr>@endif
                <tr class="is-final"><td colspan="3" class="lbl">Total Pendapatan Keseluruhan</td><td class="num">{{ $n($s->total) }}</td></tr>
            </tfoot></table></div>
        </div>

        <div class="st-stack">
            <div class="st-sec">
                <div class="st-bar"><h2>{{ __('Destination account and NPWP') }}</h2></div>
                <dl class="st-kv">
                    <div><dt>{{ __('Bank') }}</dt><dd>{{ $profile?->bankname ?: '—' }}</dd></div>
                    <div><dt>{{ __('Nama pemilik rekening') }}</dt><dd>{{ $profile?->accountname ?: '—' }}</dd></div>
                    <div><dt>{{ __('Nomor rekening') }}</dt><dd>{{ $mask($profile?->accountnumber) }}</dd></div>
                    <div><dt>{{ __('NPWP number') }}</dt><dd>{{ $npwp ?: '—' }}</dd></div>
                </dl>
            </div>
            <div class="st-sec">
                <div class="st-bar"><h2>{{ __('Transfer proof and tax invoice') }}</h2></div>
                @if (!$proofUrl && !$s->tax_invoice_url)<p class="muted">{{ __('Bukti transfer belum dilampirkan.') }}</p>@endif
                @if ($proofUrl)
                    <a class="st-dl" href="{{ $proofUrl }}" target="_blank" rel="noopener"><span class="ic material-icons-outlined" aria-hidden="true">description</span><div><b>{{ __('Unduh bukti transfer') }}</b><small>{{ $proof?->original_name ?: 'Dokumen pembayaran settlement' }}</small></div><span class="go material-icons-outlined" aria-hidden="true">download</span></a>
                @endif
                @if ($s->tax_invoice_url)
                    <a class="st-dl" href="{{ $s->tax_invoice_url }}" target="_blank" rel="noopener"><span class="ic material-icons-outlined" aria-hidden="true">receipt_long</span><div><b>{{ __('Unduh faktur pajak') }}</b><small>{{ $s->tax_invoice?->original_name ?: 'Dokumen faktur pajak' }}</small></div><span class="go material-icons-outlined" aria-hidden="true">download</span></a>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-transactions.css') }}?v={{ filemtime(public_path('css/sf-transactions.css')) }}" rel="stylesheet" />
@endpush
