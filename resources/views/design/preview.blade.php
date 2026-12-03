{{-- Local-only preview of the shared components. Sample content, never real data. --}}
@extends('layouts.app')
@section('title', 'Design System')

@section('content')
<div class="ds ds-preview">
    <h1>Design System — Premium Semi-3D</h1>
    <p class="ds-note">Halaman pratinjau lokal. Isi di bawah hanya contoh tampilan, bukan data.</p>

    <h2>Warna dan elevasi</h2>
    <div class="ds-row">
        @foreach (['--ds-red' => 'Merah #ED3024', '--ds-orange' => 'Oranye #FF9629', '--ds-gradient' => 'Gradien', '--ds-success' => 'Berhasil', '--ds-warning' => 'Peringatan', '--ds-info' => 'Info', '--ds-danger' => 'Bahaya'] as $token => $label)
            <div class="ds-swatch"><i style="background:var({{ $token }})"></i>{{ $label }}</div>
        @endforeach
    </div>

    <h2>Kartu</h2>
    <div class="ds-grid">
        <article class="ds-tile ds-lift"><div class="ds-figure"><span class="ds-orb material-icons-outlined" aria-hidden="true">album</span><div><strong>1.745</strong><small>Kartu statistik (sorot saya)</small></div></div></article>
        <article class="ds-tile"><h3>Kartu informasi</h3><p>Permukaan terangkat halus dengan garis tipis dan sorot dalam.</p></article>
        <article class="ds-tile ds-selected"><h3>Terpilih</h3><p>Garis oranye dan cahaya lembut.</p></article>
        <article class="ds-tile ds-lift"><h3>Kartu aksi</h3><p>Naik 2px saat disorot.</p><button type="button" class="ds-btn ds-primary">Mulai</button></article>
        <article class="ds-tile"><div class="ds-empty"><span class="material-icons-outlined" aria-hidden="true">inbox</span><strong>Belum ada data</strong><span>Keadaan kosong dengan arahan.</span></div></article>
        <article class="ds-tile"><div class="ds-empty"><span class="ds-spinner ds-large" aria-hidden="true"></span><span role="status">Memuat data...</span></div></article>
    </div>

    <h2>Tab</h2>
    <div class="ds-tabs" role="tablist" aria-label="Contoh tab">
        @foreach (['Pending' => 'hourglass_empty', 'Under Review' => 'fact_check', 'Uploading' => 'cloud_upload', 'Published' => 'published_with_changes'] as $label => $icon)
            <button type="button" class="ds-tab" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}"><span class="material-icons-outlined" aria-hidden="true">{{ $icon }}</span>{{ $label }}</button>
        @endforeach
    </div>

    <h2>Tombol</h2>
    <div class="ds-row">
        <button type="button" class="ds-btn ds-primary"><span class="material-icons-outlined" aria-hidden="true">add</span>Primary</button>
        <button type="button" class="ds-btn"><span class="material-icons-outlined" aria-hidden="true">download</span>Secondary</button>
        <button type="button" class="ds-btn ds-danger">Danger</button>
        <button type="button" class="ds-btn ds-icon" aria-label="Ubah" title="Ubah"><span class="material-icons-outlined" aria-hidden="true">edit</span></button>
        <button type="button" class="ds-btn ds-primary" disabled>Disabled</button>
        <button type="button" class="ds-btn ds-primary" aria-busy="true"><span class="ds-spinner" aria-hidden="true"></span>Menyimpan...</button>
        <div class="dropdown">
            <button type="button" class="ds-btn" data-bs-toggle="dropdown" aria-expanded="false">Menu<span class="material-icons-outlined" aria-hidden="true">expand_more</span></button>
            <div class="dropdown-menu ds-menu">
                <a class="dropdown-item" href="#"><span class="material-icons-outlined" aria-hidden="true">visibility</span>Lihat</a>
                <a class="dropdown-item" href="#"><span class="material-icons-outlined" aria-hidden="true">edit</span>Ubah</a>
            </div>
        </div>
        <button type="button" class="ds-btn" data-bs-toggle="modal" data-bs-target="#ds-sample">Buka modal</button>
    </div>

    <h2>Form</h2>
    <form class="ds-tile" onsubmit="return false">
        <div class="ds-grid">
            <label class="ds-field">Nama<input class="ds-input" type="text" placeholder="Tulis nama"></label>
            <label class="ds-field">Kata sandi<input class="ds-input" type="password" value="contoh" autocomplete="off"></label>
            <label class="ds-field">Pilihan<select class="ds-input"><option>Single</option><option>Album</option></select></label>
            <label class="ds-field">Tanggal<input class="ds-input" type="date"></label>
            <label class="ds-field">Cari<input class="ds-input" type="search" placeholder="Cari rilis..."></label>
            <label class="ds-field">Berkas<input class="ds-input" type="file"></label>
            <label class="ds-field ds-invalid">Email<input class="ds-input" type="email" value="salah@" aria-invalid="true"><small>Format email belum benar.</small></label>
            <label class="ds-field ds-valid">Kode<input class="ds-input" type="text" value="SF-001"><small>Kode tersedia.</small></label>
            <label class="ds-field">Nonaktif<input class="ds-input" type="text" value="Tidak bisa diubah" disabled></label>
            <label class="ds-field">Catatan<textarea class="ds-input" rows="2"></textarea></label>
        </div>
        <div class="ds-row" style="margin-top:16px">
            <label class="ds-check"><input type="checkbox" checked>Checkbox</label>
            <label class="ds-check"><input type="radio" name="ds-radio" checked>Pilihan A</label>
            <label class="ds-check"><input type="radio" name="ds-radio">Pilihan B</label>
            <label class="ds-check"><input type="checkbox" class="ds-switch" role="switch" checked>Switch</label>
        </div>
    </form>

    <h2>Tabel dan status</h2>
    <div class="ds-data">
        <table>
            <thead><tr><th>Contoh rilis</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach (config('release-status') as $key => [$label, $color])
                    <tr>
                        <td>Judul contoh {{ $loop->iteration }}</td>
                        <td><span class="ds-pill" style="--pill:{{ $color }};--pill-text:{{ in_array($key, ['pending', 'revision']) ? '#1f1300' : '#fff' }}">{{ $label }}</span></td>
                        <td><button type="button" class="ds-btn ds-icon" aria-label="Lihat"><span class="material-icons-outlined" aria-hidden="true">visibility</span></button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('modals')
<div class="modal fade ds-sheet" id="ds-sample" tabindex="-1" aria-labelledby="ds-sample-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds">
            <div class="modal-header"><h2 class="modal-title fs-5" id="ds-sample-title">Contoh modal</h2><button type="button" class="ds-btn ds-icon" data-bs-dismiss="modal" aria-label="Tutup"><span class="material-icons-outlined" aria-hidden="true">close</span></button></div>
            <div class="modal-body">Header, isi, dan tombol tersusun jelas.</div>
            <div class="modal-footer"><button type="button" class="ds-btn" data-bs-dismiss="modal">Batal</button><button type="button" class="ds-btn ds-primary" data-bs-dismiss="modal">Simpan</button></div>
        </div>
    </div>
</div>
@endpush

@push('css')
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
<style>
.ds-preview { display:grid; gap:14px; min-width:0; }
.ds-preview > h1 { margin:0; font-size:28px; font-weight:800; } .ds-preview > h2 { margin:14px 0 0; font-size:17px; font-weight:700; }
.ds-preview h3 { font-size:15px; font-weight:700; } .ds-note { margin:0; color:var(--ds-text-2); }
.ds-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr)); gap:16px; }
.ds-row { display:flex; flex-wrap:wrap; align-items:center; gap:14px; }
.ds-swatch { display:grid; gap:6px; justify-items:center; font-size:12px; } .ds-swatch i { width:72px; height:44px; border-radius:var(--ds-r-md); box-shadow:var(--ds-e2); }
</style>
@endpush
