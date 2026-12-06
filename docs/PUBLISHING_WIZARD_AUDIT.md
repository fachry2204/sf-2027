# Audit - Pengajuan Publishing Baru (user + admin)

Halaman: `/v2/publishing/create` dan `/v2/admin/publishing/create` (wizard React, hanya dirender di `#react-root`).
Backup: `docs/backups/publishing-wizard/`.

## Diubah (hanya tampilan, tanpa menyentuh React/route/logika)
- Blade membungkus root dengan `<div class="sf-wz sf-pw">` dan memuat `public/css/sf-wizard.css` (gaya wizard rilis) + `public/css/sf-publishing-wizard.css` (baru).
- Kartu, stepper, tombol gradien merek, input, pill sumber track, panel "Admin only".

## Tidak diubah
Komponen React, build `public/build`, route, permission, endpoint, DB.

## Diuji (DB sementara, sudah dihapus)
User: gelap 1280 dan 390px. Admin: gelap + terang. Tidak ada overflow horizontal di 390px.
Belum diuji: langkah 2-3, simpan draf/kirim, admin di HP, 768/1024px, mode terang sisi user.
