# Halaman All Releases — Audit dan Rencana

Status: Fase 1 dan 2. Belum ada kode yang diubah. Menunggu persetujuan.

## Audit

| Hal | Kondisi |
|---|---|
| Route | `GET /v2/admin/releases` (`v2.admin.release.index`); `auth`, `verified`, `can:admin`, `can:view-releases`. `/admin/releases` mengalihkan ke sini |
| View | `resources/views/v2/releases/admin/index.blade.php` (Blade, jQuery DataTables, 480 baris) |
| Controller | `ReleasePageController::index` (hitungan); data tabel `MainController::get_data` (`admin.releases.get_data`) |
| Status | `pending`, `revision`, `review`, `uploading`, `rejected`, `released`, `all`, `draft`. Tanpa `view-releases-all` hanya Published |
| Tabel | Server-side: cari, urut, halaman. Satu tabel per status; delapan permintaan data dimuat sekaligus |
| Kolom | Album, Number of Tracks, Release Status, Release Date, Uploaded By, Aggregator, Uploaded At, Action. Published dan All juga **Verified At** dan **Contract Expiry Date** |
| Aksi baris | Hanya View. Backend juga mendukung Edit (`edit-releases`) dan hapus (`delete-releases`, dari halaman detail) |
| Pencarian | Judul, artis, nama pengunggah. Tidak mencakup ISRC, UPC, atau kontrak |
| Export | `POST /admin/releases/export/releases` dan `/tracks`, CSV |
| Create | `v2.admin.release.create` (`create-releases`) |
| Tema | `html[data-bs-theme]`; belum memakai gaya baru |

## Temuan (perilaku yang sudah ada)

| # | Temuan | Dampak |
|---|---|---|
| 1 | Kartu "Albums Released" dan "Singles Released" menghitung **semua** rilis, termasuk draft, pending, dan ditolak. Data lokal: album 144 (terbit 130), single 1.812 (terbit 1.615) | Angka salah label |
| 2 | Tab "All Releases" menghitung draft, tetapi tabelnya tidak menampilkan draft | Jumlah tab tidak cocok dengan isi |
| 3 | Urut "Number of Tracks" sebenarnya mengurutkan tipe rilis; urut "Verified At" dan "Contract Expiry" tidak bekerja | Sorting menyesatkan |
| 4 | Hitungan kartu dan export tidak mengikuti batas `view-releases-all`: akun terbatas (misalnya Partner) melihat total semua rilis dan **bisa mengekspor semua rilis dan track** | Kebocoran data ke akun terbatas |

Angka pada mockup (144 dan 1.812) adalah angka salah label dari temuan 1. Tren "+12% dari bulan lalu" belum ada datanya.

## Rencana desain

- Tetap Blade + DataTables; endpoint, route, dan izin tidak diubah. Tanpa dependency baru, tanpa build.
- **Header:** breadcrumb Workspace / Aggregator / All Releases, judul dengan garis oranye, deskripsi, hiasan gelombang dan foto headphone dari aset yang ada (logo resmi), tiga tombol (export outline, Create gradien).
- **Kartu:** Albums, Singles, Total Tracks dengan ikon; Plus Jakarta Sans untuk angka.
- **Filter status:** delapan tombol dengan jumlah, aktif gradien oranye; bisa digulir di ponsel; status dibawa di URL (`?status=`), pencarian `?q=` dipertahankan.
- **Tabel:** artwork 48px dengan placeholder, judul dan artis; badge amber/orange/blue/purple/red/green/grey; Show entries, kotak cari, pagination bergaya; loading, kosong, dan pesan gagal dengan tombol coba lagi.
- **Kolom Verified At dan Contract Expiry dipertahankan** walau tidak ada di mockup.
- **Aksi:** tombol View (ikon mata) dan menu "…" berisi Edit bila diizinkan.
- Data tiap tab baru dimuat saat tab dibuka.
- Font Inter dan Plus Jakarta Sans pada halaman ini; kontras diperiksa di kedua tema.
- Mobile: kartu satu kolom, tombol penuh, tabel bergulir di dalam kartunya sendiri.

## File

- `resources/views/v2/releases/admin/index.blade.php`
- `public/css/sf-releases.css` (baru)
- `resources/lang/id.json`
- `ReleasePageController.php`, `MainController.php` (hanya bila perbaikan temuan disetujui)
- `tests/Feature/AllReleasesPageTest.php` (baru)

Tidak diubah: sidebar, topbar, halaman daftar rilis customer, alur status.

## Perlu keputusan

1. **Temuan 1–3:** disarankan diperbaiki (kartu hanya menghitung yang terbit; "All" tidak menghitung draft; urutan kolom dibetulkan).
2. **Temuan 4:** disarankan diperbaiki (hitungan dan export mengikuti izin).
3. **Tren persentase:** disarankan tidak ditampilkan dulu; atau dihitung dari rilis yang diverifikasi bulan ini dibanding bulan lalu.

## Rencana uji

Hitungan per status; akun terbatas hanya Published; filter, cari, urut, halaman; export dan Create; menu aksi sesuai izin; terang/gelap; 1920, 1440, 1366, 1024, 768, 390, 360; database uji terpisah.

## Implementasi

Disetujui: rencana dan keempat temuan. Tren persentase tidak ditampilkan.
Tambahan temuan saat menulis ulang: judul, artis, nama pengunggah, dan aggregator sebelumnya dimasukkan ke halaman admin sebagai HTML (XSS tersimpan); kini sebagai teks.
Tombol View hanya tampil bagi yang punya `view-releases-all` (halaman detail memang menolak selain itu).
File: view All Releases, `public/css/sf-releases.css`, `ReleasePageController`, `MainController`, `id.json`, `tests/Feature/AllReleasesPageTest.php`. Cadangan di `docs/backups/releases/`. Belum di-commit atau di-deploy.
