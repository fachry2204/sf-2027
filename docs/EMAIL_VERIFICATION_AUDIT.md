# Halaman Verifikasi Email — Audit dan Rencana

Status: Fase 1 dan 2 selesai. Belum ada kode yang diubah. Menunggu persetujuan.

## Audit

| Hal | Kondisi sekarang |
|---|---|
| Halaman | `resources/views/auth/verify.blade.php` (Blade, layout `layouts.guest`, teks Inggris) |
| Controller | `Auth\VerificationController` (trait `VerifiesEmails` dari laravel/ui) |
| Route | `GET email/verify` (verification.notice), `GET email/verify/{id}/{hash}` (verification.verify, signed), `POST email/resend` (verification.resend) |
| Middleware | `auth`; `signed` untuk verify; `throttle:6,1` untuk verify dan resend (jatah bersama) |
| Kirim ulang | JSON mengembalikan 202; sudah terverifikasi 204; kelebihan 429 dengan header `Retry-After` |
| Notifikasi | `VerifyEmail` bawaan Laravel, dikirim langsung (bukan antrean). `QueuedVerifyEmail` ada tetapi tidak dipakai |
| Masa berlaku tautan | 60 menit |
| Email yang ditampilkan | Pengguna yang sedang login (registrasi memanggil `Auth::login`) |
| Logout | `POST logout` dengan CSRF |
| Ganti email | **Tidak ada** route maupun form untuk pengguna belum terverifikasi |
| Bahasa | Pemilih EN/ID sudah ada (`layouts.locale-toggle`, cookie `locale`); default aplikasi EN |
| Aset | Logo `public/images/soundfresh-logo.webp` (untuk latar gelap); latar belum ada di proyek (dikirim pengguna) |
| Font | Layout memakai Noto Sans; Inter dan Plus Jakarta Sans dipasang per halaman seperti di registrasi |
| Email lokal | `MAIL_MAILER=log`, jadi di lokal email tidak benar-benar terkirim. Produksi belum dicek |

## Temuan

1. `show()` mengirim email **setiap kali halaman dibuka**, tanpa batas. Setiap refresh atau ganti bahasa mengirim email baru. Registrasi tidak memicu event `Registered`, jadi pengiriman pertama bergantung pada kode ini; tidak boleh sekadar dihapus.
2. Jika pengiriman gagal saat halaman dibuka, pengguna mendapat error 500.
3. Ganti alamat email tidak didukung.

## Rencana desain

- Blade + sedikit JavaScript bawaan (mengikuti halaman login); tanpa dependency dan tanpa build.
- Latar konser penuh layar + lapisan gelap; panel gelap di tengah (maks 760px, radius 28px, garis oranye tipis).
- Isi: logo, ikon `mark_email_read` (Material Icons yang sudah terpasang), judul, pil email, instruksi, kartu "Belum menerima email?", tombol kirim ulang, Logout.
- Pemilih bahasa tetap di kanan atas.
- Tautan "Ganti Alamat Email" **tidak ditampilkan**.
- Kirim ulang: `fetch` POST ke `verification.resend` dengan CSRF. Status: mengirim, berhasil (202), sudah terverifikasi (204, alihkan), dibatasi (429, hitung mundur dari `Retry-After`), sesi habis (419/401), gagal. Tanpa JavaScript tetap berfungsi lewat form biasa.
- Teks lewat `__()` dan `resources/lang/id.json`. Halaman ini default Bahasa Indonesia jika pengguna belum memilih bahasa.
- Token: gradien `#FFAA00 → #FF7900 → #F44324`, panel `rgba(10,10,12,.94)`, judul Plus Jakarta Sans, isi Inter.
- Mobile: margin 16px, tombol selebar panel, boleh digulir, email panjang terbungkus.

## File yang akan diubah

- `resources/views/auth/verify.blade.php`
- `resources/lang/id.json`
- `public/images/soundfresh-verification-bg.webp` (baru, dari gambar yang dikirim)
- `app/Http/Controllers/Auth/VerificationController.php` (hanya jika perbaikan temuan 1–2 disetujui)
- `tests/Feature/EmailVerificationPageTest.php` (baru)

## Perlu keputusan

- **Temuan 1–2 (disarankan diperbaiki):** kirim otomatis hanya sekali per sesi login; refresh tidak mengirim lagi; kegagalan kirim tampil sebagai pesan di halaman.
- **Ganti alamat email:** butuh route dan validasi baru. Usulan terpisah: `PUT email/change` khusus pengguna belum terverifikasi, wajib password saat ini, email unik, throttle, lalu kirim verifikasi ke alamat baru.

## Rencana uji

Pengguna belum terverifikasi melihat halaman dengan emailnya; sudah terverifikasi dialihkan; kirim ulang 202 dan 429; refresh tidak mengirim ulang (bila disetujui); notifikasi dipalsukan dan database uji terpisah; cek visual 1920, 1440, 1366, 1024, 768, 390, 360.

## Implementasi (3 Desember 2026)

Disetujui "APPROVE + perbaiki"; temuan 1 dan 2 diperbaiki, ganti email tidak dikerjakan.
File: `verify.blade.php`, `VerificationController.php`, `resources/lang/id.json`, `public/images/soundfresh-verification-bg.webp`, `tests/Feature/EmailVerificationPageTest.php`. Cadangan di `docs/backups/verify/`.
Route, middleware, throttle, skema database, dan notifikasi tidak diubah. Menunggu persetujuan.
