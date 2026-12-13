# Audit: Pengaturan Integrasi (WhatsApp, SMTP, FTP)

Tanggal: 2026-12-08. Status: audit dan rancangan. Belum ada kode yang diubah.

Tujuan: admin bisa mengatur WA gateway, SMTP Google dan FTP WD Cloud dari aplikasi, bukan dari `.env`, tanpa menurunkan keamanan.

## 1. Kondisi sekarang

### WhatsApp gateway
- Kode: `app/Services/WhatsAppService.php`. Dipakai sebagai channel notifikasi.
- Membaca `env()` langsung di 5 tempat: `WHATSAPP_API_URL`, `WHATSAPP_API_TOKEN`, `WHATSAPP_API_NUMBER`. `WHATSAPP_API_SECRET` ada di `.env` tapi tidak dipakai kode.
- `config/services.php` punya `whatsapp.url`, tapi service tidak memakainya.
- **Temuan (bug yang sudah ada):** `env()` di luar folder `config/` mengembalikan `null` kalau server menjalankan `php artisan config:cache`. Pada kondisi itu WA diam-diam tidak terkirim (service langsung `return`).
- **Temuan keamanan:** `CURLOPT_SSL_VERIFYPEER` dan `CURLOPT_SSL_VERIFYHOST` dimatikan. Token API bisa disadap kalau koneksinya dibelokkan (man-in-the-middle).
- Pesan terkirim dicatat di tabel `notify_whatsapp`.

### SMTP (Google)
- `config/mail.php`, mailer `smtp`, membaca `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `MAIL_MAILER`.
- Ada 15 file di `app/` yang mengirim email atau notifikasi. Semuanya lewat config, jadi cukup menimpa config dan tidak perlu mengubah pemanggilnya.
- Lokal: `MAIL_MAILER=log` (tidak benar-benar mengirim).

### FTP (WD Cloud)
- `config/filesystems.php` disk `ftp`, membaca `FTP_HOST`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_PORT`, `FTP_ROOT`, `FTP_PASSIVE`, `FTP_SSL`, `FTP_TIMEOUT`.
- Dipakai `TrackFileBackupService` (job harian `BackupTrackFiles`). Setelah upload berhasil dan SHA-256 cocok, **file lokal dihapus**, jadi salah setting FTP berakibat langsung ke file master WAV.

### Infrastruktur yang sudah ada dan bisa dipakai ulang
| Bagian | Kondisi |
|---|---|
| Tabel `app_settings` (key/value) | Ada di DB, migration `2026_12_07_100000_create_app_settings_table.php`. Masih berisi 7 baris `gemini_*` sisa fitur Gemini yang sudah dihapus. |
| Model `App\Models\Setting` (`read`, `write`) | Ada. |
| Permission `manage-settings` (kategori `system`) | Ada di `access_permissions`, saat ini hanya dimiliki role **Super Admin**. |
| Pola halaman Settings | Pernah ada (`Admin\SettingsController`, `/admin/settings`, dihapus di commit `f4a8611`), dan bisa dipakai sebagai contoh: enkripsi `Crypt`, key ditampilkan tersamar, tombol tes. |
| Log aktivitas | Tabel `logs` lewat `App\Logging\DatabaseLogger` (`Log::info(...)` sudah mencatat user, IP dan URL). |
| Sidebar | Grup sistem `@canany(['view-logging','view-roles','manage-automation','manage-settings'])` masih ada. Item Settings sudah dihapus. |

## 2. Risiko pemindahan ke database

| Risiko | Dampak | Penanganan |
|---|---|---|
| Dump atau backup DB bocor | Password SMTP, FTP dan token WA terbaca | Rahasia dienkripsi dengan `Crypt` (kunci `APP_KEY` tetap di `.env`, tidak di DB) |
| Akun admin dibobol | Penyerang mengganti SMTP/FTP ke server miliknya, misalnya mengalihkan backup WAV | Hanya `manage-settings` (Super Admin), wajib konfirmasi password saat simpan, semua perubahan dicatat |
| Password tampil di form atau HTML | Terlihat lewat layar atau cache browser | Rahasia tidak pernah dikirim balik ke browser. Kolom kosong berarti "tetap pakai yang lama" |
| Salah ketik setting FTP | Backup gagal. Untuk FTP yang salah alamat tapi bisa ditulis, file lokal tetap aman karena dihapus hanya setelah SHA-256 cocok | Tombol "Tes koneksi" sebelum menyimpan. Job backup tetap memverifikasi hash |
| `APP_KEY` diganti | Semua rahasia tersimpan tidak bisa dibaca | Ditulis di halaman dan dokumentasi. Pesan error jelas, dan aplikasi otomatis jatuh ke nilai `.env` |
| DB tidak bisa diakses saat boot | Aplikasi error | Baca setting dibungkus try/catch dan jatuh ke `.env` |

## 3. Rancangan

### Penyimpanan
- Pakai tabel `app_settings` yang sudah ada. **Tidak perlu migration baru.**
- Key: `wa.url`, `wa.number`, `wa.token`*, `mail.host`, `mail.port`, `mail.encryption`, `mail.username`, `mail.password`*, `mail.from_address`, `mail.from_name`, `ftp.host`, `ftp.port`, `ftp.root`, `ftp.username`, `ftp.password`*, `ftp.ssl`, `ftp.passive`. (* = dienkripsi)
- Baris `gemini_*` yang tersisa dihapus (perlu persetujuan, karena ini menghapus data).

### Cara diterapkan ke aplikasi
- Satu service kecil, misalnya `IntegrationSettings`, dipanggil di `AppServiceProvider::boot()`. Ia membaca `app_settings` sekali (di-cache), lalu menimpa `config(['mail.mailers.smtp...', 'filesystems.disks.ftp...', 'services.whatsapp...'])` **hanya untuk field yang terisi**. Field kosong tetap memakai `.env`.
- `WhatsAppService` diubah dari `env()` ke `config('services.whatsapp.*')`. Ini sekaligus memperbaiki bug `config:cache`. `config/services.php` ditambah `token` dan `number`.
- Cache dibersihkan setiap kali disimpan.

### Halaman
- Route `/admin/settings` (GET dan PUT), plus `POST /admin/settings/test/{wa|mail|ftp}`, dengan middleware `can:manage-settings`.
- Tiga tab: WhatsApp, Email (SMTP), Backup (FTP). Desain mengikuti skill `soundfresh-ui` (light dan dark, kartu semi-3D, switch untuk SSL/passive).
- Field rahasia: input password kosong dengan keterangan "Tersimpan •••• (diubah 2026-12-08 oleh X)" dan pilihan "Hapus".
- Simpan memerlukan password akun admin (konfirmasi ulang).
- Tombol tes:
  - WA: kirim pesan tes ke nomor admin yang login.
  - SMTP: kirim email tes ke email admin.
  - FTP: tulis, baca, lalu hapus file kecil `tracks/.soundfresh-test`.
- Label sumber per bagian: "Dari Pengaturan" atau "Dari .env".
- Item menu "Pengaturan" kembali di grup sistem sidebar.

### Log
- Setiap simpan: `Log::info('Integration settings updated', ['section' => 'ftp', 'fields' => ['host','password']])`. Hanya nama field, tidak pernah isinya.
- Setiap tes: hasil berhasil atau gagal beserta pesan error (tanpa kredensial).

### Keamanan tambahan
- WA: nyalakan lagi verifikasi SSL (bisa ada opsi "izinkan sertifikat tidak valid" kalau gateway memakai self-signed). **Perlu persetujuan**, karena bisa memutus gateway yang sekarang memakai sertifikat tidak valid.
- Validasi input: host tanpa skema untuk FTP/SMTP, URL `https` untuk WA, port 1–65535, email valid.
- Rate limit pada tombol tes (misalnya 10 per menit).

## 4. Tes
- Feature test di DB `soundfresh_test_*` dengan `MAIL_MAILER=array`, WA dan FTP dipalsukan (`Http::fake`, `Storage::fake('ftp')`):
  - non-Super Admin mendapat 403,
  - rahasia tersimpan terenkripsi dan tidak muncul di HTML,
  - field kosong tidak menimpa nilai lama,
  - config tertimpa dengan benar dan jatuh ke `.env` kalau kosong,
  - log tidak berisi password.
- Visual QA light dan dark di 1440, 1024, 768 dan 390.

## 5. Perkiraan file

| File | Perubahan |
|---|---|
| `app/Services/IntegrationSettings.php` | baru |
| `app/Http/Controllers/Admin/SettingsController.php` | baru |
| `resources/views/admin/settings/index.blade.php` | baru |
| `app/Providers/AppServiceProvider.php` | memanggil service di `boot()` |
| `app/Services/WhatsAppService.php` | `env()` diganti `config()`, SSL (opsional) |
| `config/services.php` | `whatsapp.token`, `whatsapp.number` |
| `routes/web/admin.php`, `resources/views/layouts/sidebar.blade.php` | route dan menu |
| `resources/lang/id.json` | teks |
| `tests/Feature/IntegrationSettingsTest.php` | baru |

Tidak ada migration, tidak ada dependency baru, dan tidak ada perubahan pada pengirim email atau job backup.

## 6. Butuh keputusan
1. Hapus baris `gemini_*` di `app_settings`?
2. Nyalakan verifikasi SSL WA sekarang, atau jadikan opsi?
3. Konfirmasi password saat simpan: wajib (disarankan) atau tidak?

WAITING FOR USER APPROVAL — MODULE INTEGRATION SETTINGS
