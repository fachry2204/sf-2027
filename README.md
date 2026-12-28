# Dimensi Suara

Panel admin dan portal pengguna untuk distribusi musik dan publishing: rilis dan lagu, laporan royalti dari mitra distribusi, settlement, transaksi, kontrak digital, dan analytics per pengguna. Situs produksi: https://dimensisuara.id

## Teknologi

- Laravel 11, PHP 8.2 atau lebih baru, Composer 2
- MySQL di produksi (SQLite cukup untuk tes dan pengembangan)
- Vite untuk CSS dan JS, Bootstrap 5, DataTables, ApexCharts
- Antrean memakai database, dijalankan oleh scheduler setiap menit
- Berkas rilis diarsipkan ke Google Drive lewat rclone

Document root aplikasi adalah folder `public`.

## Menjalankan di lokal

1. `cp .env.example .env`, lalu isi database, SMTP, dan kredensial Google Drive.
2. `composer install`
3. `php artisan key:generate`
4. `php artisan migrate`
5. `npm install && npm run build`
6. `php artisan serve`

Logo dan favicon tidak ada di kode. Unggah lewat menu Setting di panel admin (logo terang, logo gelap, favicon).

Dua berkas perlu ditaruh di `storage/app`: `sign.jpeg` (tanda tangan perusahaan untuk kontrak) dan berkas JSON service account Google Drive (nama berkasnya diisi di `GOOGLE_SERVICE_ACCOUNT_KEY_JSON`).

## Tugas terjadwal

Tambahkan satu entri cron di server:

```
* * * * * php /path/ke/aplikasi/artisan schedule:run
```

Scheduler menjalankan antrean notifikasi, pengarsipan Drive, dan pekerjaan lain yang terdaftar di `routes/console.php`.

## Tes

```
npm run build
php artisan test
```

Sebagian tes memerlukan manifest Vite, jadi jalankan `npm run build` lebih dulu.

## Deploy

Setiap push ke `main` menjalankan `.github/workflows/deploy.yml`, yang masuk ke server lewat SSH dan menjalankan `deploy/deploy.sh`. Skrip itu menyalin berkas yang berubah sejak deploy terakhir dan menjalankan hanya migrasi yang baru ditambahkan, satu per satu.

Yang perlu diketahui:

- Workflow memerlukan tiga secret repositori: `DEPLOY_HOST`, `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`. Cara memasangnya ada di komentar `deploy/install.sh`.
- Perubahan di `composer.json` atau `composer.lock` menghentikan deploy. Jalankan composer di server secara manual, lalu deploy ulang.
- Folder `public/build` tidak ada di git dan tidak dibangun oleh deploy. Perubahan CSS atau JS di `resources/` perlu `npm run build` di server.
- Jangan menjalankan `php artisan migrate` polos di produksi. Gunakan `php artisan migrate --path=database/migrations/<berkas>.php --force`.
- Tidak ada rollback otomatis. Perbaikan berarti commit baru.
