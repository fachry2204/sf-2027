# Audit — Daftar "Semua Publishing"

Halaman: `/admin/publishing` (`v2.admin.publishing.index`), view `resources/views/v2/publishing/admin/index.blade.php`, gaya `public/css/sf-publishing.css` (prefix `pb-`).
Backup view lama: `docs/backups/publishing-list/index.blade.php`.

## Diubah (hanya tampilan)
- Header, tombol Draft + Buat Publishing, tab status dengan hitungan, kartu tabel, pencarian, empty state, paginasi "Sebelumnya/Berikutnya".
- Hitungan tab diambil dari `recordsTotal` respons DataTables yang sudah ada.
- Semua teks buatan pengguna (judul, artis, pengunggah) kini di-escape di JavaScript (sebelumnya tidak).

## Tidak diubah
Route, permission, controller, endpoint `admin.publishing.get_data`, skema DB, modal hapus.

## Temuan, butuh persetujuan
- Referensi desain menulis placeholder "…atau ISRC…", tetapi pencarian backend (`MainController::get_data`) mencakup judul, artis, pengunggah (ISRC ditambahkan atas persetujuan). Placeholder dibuat sesuai kenyataan. Menambah ISRC = perubahan backend kecil (`orWhere('isrc','like',…)`).
- Label tab "Under Review", "Completed", dll. dipertahankan seperti di referensi.
- Konsol: 404 aset pada setiap halaman (lama, di luar modul ini).

## Diuji (DB sementara, bukan DB aplikasi)
Gelap/terang, 1280 dan 390px, tab + hitungan, `?status=`, pencarian + empty state, escape HTML, modal hapus terbuka dengan URL benar.
Belum diuji: 768/1024/360px, hapus sungguhan, data nyata `localhost:8002`.

## Sisi user (/v2/publishing)
View lama: docs/backups/publishing-customer/. Desain sama dengan admin, tab status (Semua, Pending, Under Review, Completed, Rejected, Dibatalkan [cancelled+expired]) plus tombol Draft; semua filter di sisi klien dari data yang sudah ada, tanpa perubahan backend.
