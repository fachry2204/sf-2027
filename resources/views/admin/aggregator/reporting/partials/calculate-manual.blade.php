@if($report->status === 'pending_calculation')
@php
    $calcTotal = $report->rows()->count();
    $calcDone  = $report->rows()->where('idr_rate', $report->idr_rate)->count();
    $calcPct   = $calcTotal > 0 ? (int) floor($calcDone / $calcTotal * 100) : 0;
@endphp
<section class="card mb-4" aria-label="Calculation Manual">
    <div class="card-body">
        <h5>Calculation Manual</h5>
        <p>Jika automation atau worker belum berjalan, hitung pendapatan laporan ini langsung dari halaman ini. Pastikan mata uang dan kurs sudah benar sebelum memulai.</p>
        <div class="d-flex justify-content-between small mb-1"><span id="report-calculation-progress" role="status" aria-live="polite">{{ $calcDone > 0 ? number_format($calcDone,0,',','.').' dari '.number_format($calcTotal,0,',','.').' baris sudah dihitung.' : 'Belum ada baris yang dihitung. Klik Calculation Manual untuk memulai.' }}</span><span id="report-calculation-pct">{{ $calcPct }}%</span></div>
        <div class="progress mb-3" style="height:12px"><div id="report-calculation-bar" class="progress-bar" role="progressbar" style="width:{{ $calcPct }}%" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $calcPct }}"></div></div>
        @can('upload-reporting')
        <button id="calculate-report-manual" type="button" class="btn btn-primary">Calculation Manual</button>
        @endcan
        <a href="{{ route('admin.releases.reporting.show',$report->id) }}" class="btn btn-outline-primary">Perbarui Progres</a>
        <p class="form-text mb-0 mt-2">Maksimal 250 baris per tahap. Biarkan halaman terbuka sampai selesai. Jika terputus, klik kembali untuk melanjutkan. Hasil yang sudah dihitung dilewati; ringkasan diperbarui setelah seluruh baris selesai.</p>
    </div>
</section>
@can('upload-reporting')
@push('script')
<script>
document.getElementById('calculate-report-manual').addEventListener('click', async function () {
    const button = this;
    const progress = document.getElementById('report-calculation-progress');
    const bar = document.getElementById('report-calculation-bar');
    const pctLabel = document.getElementById('report-calculation-pct');
    window.calculating = true;
    button.disabled = true;
    button.textContent = 'Menghitung…';
    try {
        let done = false;
        while (!done) {
            const response = await fetch(@json(route('admin.releases.reporting.calculate',$report->id)), {
                method: 'POST', headers: {'Accept':'application/json', 'X-CSRF-TOKEN':@json(csrf_token())}
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'Perhitungan gagal.');
            const pct = result.total > 0 ? Math.floor((result.total - result.remaining) / result.total * 100) : 100;
            progress.textContent = `${result.total - result.remaining} dari ${result.total} baris dihitung. ${result.remaining} baris tersisa.`;
            bar.style.width = pct + '%'; bar.setAttribute('aria-valuenow', pct); pctLabel.textContent = pct + '%';
            bar.classList.add('progress-bar-striped', 'progress-bar-animated');
            done = result.done;
        }
        progress.textContent = 'Calculation selesai. Ringkasan pendapatan sudah diperbarui. Membuka hasil…';
        window.location.reload();
    } catch (error) {
        window.calculating = false;
        bar.classList.remove('progress-bar-animated'); bar.classList.add('bg-danger');
        progress.textContent = `${error.message} Klik Calculation Manual untuk melanjutkan.`;
        button.disabled = false;
        button.textContent = 'Calculation Manual';
    }
});
</script>
@endpush
@endcan
@push('script')
<script>
// Keep the counts live while a worker (not this page) is calculating.
setInterval(function () { if (!window.calculating) window.location.reload(); }, 20000);
</script>
@endpush
@endif
