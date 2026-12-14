@extends('layouts.app')
@section('title')
{{ __('My Transactions') }}
@endsection

@php
    $money = fn ($amount) => 'Rp '.number_format((float) $amount, 0, ',', '.');
    $day = fn ($value) => $value ? \Carbon\Carbon::parse($value)->locale('id')->isoFormat('D MMM YYYY') : '—';
    $cur = $currentSettlement?->status;
    $stepTwo = $cur === 'pending' ? 'is-now' : ($cur === 'transferred' ? 'is-done' : '');
@endphp

@section('content')
<div class="st">
    <div class="st-top">
        <div><h1>{{ __('My Transactions') }}</h1><p>{{ __('Riwayat settlement dan pembayaran royalti Anda.') }}</p></div>
        <div class="st-acts"><a href="{{ route('home.earnings') }}" class="st-btn is-main"><span class="material-icons-outlined" aria-hidden="true">download</span>{{ __('Ekspor riwayat') }}</a></div>
    </div>

    <div class="st-g3">
        <div class="st-sec st-kpi" style="--a:#22c55e"><span>{{ __('Total telah ditransfer') }}</span><strong>{{ $money($transferredTotal) }}</strong><small>{{ $settlements->where('status', 'transferred')->count() }} settlement</small></div>
        <div class="st-sec st-kpi" style="--a:#FF9629"><span>{{ __('Menunggu transfer') }}</span><strong>{{ $money($pendingTotal) }}</strong><small>{{ $settlements->where('status', 'pending')->count() }} settlement</small></div>
        <div class="st-sec st-kpi" style="--a:#3b82f6"><span>{{ __('Dibawa ke periode berikutnya') }}</span><strong>{{ $money($carriedTotal) }}</strong><small>{{ $outstanding->count() }} settlement</small></div>
    </div>

    <div class="st-sec">
        <div class="st-bar"><div><h2>{{ __('Status settlement saat ini') }}</h2><small>{{ $currentSettlement ? 'Periode Q'.$currentSettlement->quarter.' '.$currentSettlement->year : 'Belum ada settlement aktif' }}</small></div></div>
        <div class="st-flow">
            <div class="st-stp {{ $currentSettlement ? 'is-done' : '' }}"><i>{{ $currentSettlement ? '✓' : '1' }}</i><b>{{ __('Perhitungan selesai') }}</b><span>{{ __('Laporan telah diverifikasi') }}</span></div>
            <div class="st-stp {{ $stepTwo }}"><i>{{ $stepTwo === 'is-done' ? '✓' : '2' }}</i><b>{{ __('Menunggu transfer') }}</b><span>{{ __('Proses ke rekening Anda') }}</span></div>
            <div class="st-stp {{ $cur === 'transferred' ? 'is-done' : '' }}"><i>{{ $cur === 'transferred' ? '✓' : '3' }}</i><b>{{ __('Selesai') }}</b><span>{{ __('Dana telah ditransfer') }}</span></div>
        </div>
    </div>

    <div class="st-info"><i>i</i>{{ __('Nominal dapat berubah sesuai proses verifikasi, penyesuaian hak cipta, dan kebijakan platform distribusi.') }}</div>

    <div class="st-sec">
        <div class="st-bar"><div><h2>{{ __('Riwayat pembayaran') }}</h2><small>{{ __('Data berasal dari settlement royalti Anda.') }}</small></div>
            <div class="st-tools">
                <input id="st-search" type="search" placeholder="{{ __('Cari periode atau nominal…') }}" aria-label="{{ __('Cari periode atau nominal…') }}">
                <select id="st-status" aria-label="{{ __('Semua status') }}"><option value="">{{ __('Semua status') }}</option><option value="transferred">{{ __('Ditransfer') }}</option><option value="pending">{{ __('Menunggu transfer') }}</option><option value="carried_over">{{ __('Dibawa ke periode berikutnya') }}</option></select>
            </div></div>
        <div class="st-scroll"><table class="st-grid st-rows"><thead><tr><th>{{ __('Periode settlement') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('Dibuat') }}</th><th>{{ __('Tanggal transfer') }}</th><th class="num">{{ __('Detail') }}</th></tr></thead><tbody id="st-body">
            @forelse ($settlements as $s)
                @php
                    [$cls, $label] = match ($s->status) {
                        'transferred' => ['is-ok', 'Ditransfer'],
                        'pending' => ['is-wait', 'Menunggu transfer'],
                        default => ['is-carry', $s->skip_carryover_check ? 'Sudah digabung' : 'Dibawa ke periode berikutnya'],
                    };
                @endphp
                <tr data-status="{{ $s->status }}">
                    <td data-l="{{ __('Periode settlement') }}"><span class="st-per">Q{{ $s->quarter }} {{ $s->year }}</span>@if ($s->is_follow_up) <span class="st-pill is-carry">{{ __('Susulan') }}</span>@endif</td>
                    <td class="num" data-l="{{ __('Total') }}">{{ $money($s->total) }}</td>
                    <td data-l="{{ __('Status') }}"><span class="st-pill {{ $cls }}">{{ __($label) }}</span></td>
                    <td data-l="{{ __('Dibuat') }}">{{ $day($s->created_at) }}</td>
                    <td data-l="{{ __('Tanggal transfer') }}">{{ $s->date ? $day($s->date) : ($s->status === 'transferred' ? $day($s->updated_at) : '—') }}</td>
                    <td class="num" data-l="{{ __('Detail') }}"><a class="st-eye" href="{{ route('settlements.show', $s->id) }}" aria-label="Detail settlement Q{{ $s->quarter }} {{ $s->year }}">{{ __('View') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="st-empty">{{ __('Belum ada riwayat settlement.') }}</td></tr>
            @endforelse
        </tbody></table></div>
        <div class="st-foot"><span id="st-count">Menampilkan {{ $settlements->count() }} settlement</span></div>
    </div>
</div>
@endsection

@push('css')
    <link href="{{ URL::asset('css/sf-transactions.css') }}?v={{ filemtime(public_path('css/sf-transactions.css')) }}" rel="stylesheet" />
@endpush

@push('script')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var search = document.getElementById('st-search'), status = document.getElementById('st-status'), count = document.getElementById('st-count');
            var rows = [].slice.call(document.querySelectorAll('#st-body tr[data-status]'));
            function filter() {
                var term = search.value.toLowerCase(), state = status.value, visible = 0;
                rows.forEach(function (row) {
                    var show = (!term || row.textContent.toLowerCase().indexOf(term) > -1) && (!state || row.dataset.status === state);
                    row.hidden = !show;
                    if (show) visible++;
                });
                count.textContent = 'Menampilkan ' + visible + ' settlement';
            }
            search.addEventListener('input', filter);
            status.addEventListener('change', filter);
        });
    </script>
@endpush
