# Modul Layout — Audit dan Rencana

Status: belum ada kode yang diubah. Menunggu persetujuan.
Referensi: mockup dashboard terang dan gelap di `D:\DMSV\Soundfresh\Design web 2027` (`028edf68…png`, `cbc9173e…png`).

## Audit

| Bagian | Kondisi |
|---|---|
| Kerangka | `layouts/app.blade.php`: topbar, sidebar, `main`, overlay, offcanvas. Dipakai semua halaman dashboard |
| Topbar | `layouts/topbar.blade.php`: tombol menu, pencarian rilis (admin dengan `view-releases`), bahasa, tema, notifikasi, avatar ke profil, Logout, banner impersonate |
| Sidebar | `layouts/sidebar.blade.php` (318 baris): menu customer dan admin sesuai permission, submenu metisMenu, logo terang/gelap |
| Tema | `html[data-bs-theme]` + `localStorage.theme`, default gelap |
| CSS | Tersebar: blok inline di `head-css` (440 baris, 136 `!important`) dan di `topbar`, di atas `main.css`, `dark-theme.css`, `bootstrap-extended.css` |
| Perubahan belum di-commit | `head-css`, `sidebar`, `topbar`, `guest` sudah berubah dari pekerjaan sebelumnya |

## Dikerjakan (hanya kerangka)

- **Sidebar:** lebar 260px; terang putih, gelap `#0d0d0f`; item 44px, aktif latar gradien oranye dengan teks putih; submenu menjorok dengan garis penghubung; label grup kecil; kartu merek "SOUNDFRESH Aggregator — Distribusi Musik • Publishing • Royalti" di bawah (hiasan, tanpa tautan).
- **Topbar:** tinggi 70px; tombol menu, kolom cari lebar bersudut bulat, notifikasi berbadge, bahasa, tema, avatar dengan nama dan peran (tautan ke profil), lalu tombol Logout.
- **Latar konten:** terang `#f6f7f9`, gelap `#08080a`; pola garis dan not musik yang sekarang dihapus.
- **Mobile:** sidebar sebagai drawer dengan overlay (perilaku sekarang), topbar ringkas, tanpa scroll horizontal.
- **CSS:** satu file `public/css/sf-layout.css` berisi token kedua tema. Aturan lama untuk topbar dan sidebar dipindahkan ke sana; aturan untuk isi halaman dibiarkan.

## Tidak diubah

Nama, urutan, dan isi menu; route; permission; logo resmi; isi halaman dashboard (kartu, grafik, banner — itu Modul 3); notifikasi dan impersonate.

Menu pada mockup (Katalog Musik, Artis & Label, Distribusi, Verifikasi & QC, dan seterusnya) **tidak** diterapkan karena berbeda dari menu aplikasi. Angka badge "12" pada mockup juga tidak ada datanya.

## File

- `resources/views/layouts/{app,topbar,sidebar,head-css}.blade.php`
- `public/css/sf-layout.css` (baru)
- `resources/lang/id.json` (bila ada teks baru)
- Cadangan di `docs/backups/layout/`

## Keputusan yang diperlukan

1. **Logout (diputuskan pengguna):** tombol Logout tetap terlihat di topbar, tidak masuk dropdown. Avatar dan nama tetap menjadi tautan ke profil.
2. **Pencarian topbar:** ditambahkan pada pekerjaan sebelumnya, hanya mencari rilis, hanya admin. Disarankan dipertahankan dengan placeholder "Cari rilis, ISRC, atau UPC…" hanya jika pencarian itu memang mencakup ISRC/UPC.
3. **Ikon bantuan (?):** ada di mockup. Disarankan hanya ditampilkan bila `FAQS_URL` terisi.

## Risiko

- Berdampak ke **semua halaman**. Halaman dengan CSS sendiri bisa berubah jarak atau warnanya.
- Belum ada titik rollback (belum di-commit). Disarankan commit cadangan sebelum mulai.

## Rencana uji

Menu per peran sama sebelum dan sesudah (customer, admin, tanpa permission); buka/tutup sidebar dan submenu; notifikasi, bahasa, tema, logout, impersonate; halaman utama customer dan admin di tema terang dan gelap; 1920, 1440, 1366, 1024, 768, 390, 360; database uji terpisah.

## Implementasi

Titik rollback: commit `de03a2a` di branch `ui-redesign` (tidak di-push).
File: `public/css/sf-layout.css` (baru), `head-css`, `topbar`, `sidebar`, `id.json`, `tests/Feature/LayoutTest.php`.
Berbeda dari rencana: aturan CSS lama tidak dipindahkan atau dihapus; file baru dimuat terakhir dan menimpanya.
Modul disetujui pengguna dan di-commit.
