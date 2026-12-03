# Halaman Akun Pending — Audit dan Rencana

Status: Fase 1 dan 2 selesai. Belum ada kode yang diubah. Menunggu persetujuan.

## Audit

| Hal | Kondisi |
|---|---|
| Route | `GET /pending` (`pending`), `routes/web/customer.php`; middleware `auth`, `verified`, `can:customer` |
| Controller | `HomeController::pending` — verified dialihkan ke `home`, admin ke `admin.home`, customer lain melihat halaman |
| View | `resources/views/customer/pending.blade.php` (Blade, `layouts.app` dengan sidebar/header, teks Inggris) |
| Sumber status | `user_profiles.status`: `pending`, `needs_revision`, `blocked`, `verified` |
| Guard dashboard | `CustomerVerified` mengalihkan non-verified ke `pending` |
| Fitur di halaman sekarang | Badge status, alasan; untuk `needs_revision`: daftar perbaikan, Update Profile, Submit for Re-review (`profile.resubmit`) dengan modal; tombol "Back to Login" (logout) |
| UI | Bootstrap + Material Icons. Verifikasi email memakai Inter + Plus Jakarta Sans |
| Logo | `public/images/soundfresh-logo.webp` (resmi, untuk latar gelap) |
| Latar | Belum ada latar bersih untuk halaman ini. Mockup sudah berisi panel dan teks, tidak bisa dipakai langsung |
| URL website utama | **Tidak ada** di config maupun `.env`. `/` pada aplikasi mengalihkan ke login. "SoundFresh.id" hanya muncul di teks syarat dan ketentuan |

## Notifikasi (temuan penting)

| Kejadian | Email | WhatsApp |
|---|---|---|
| Admin menyetujui akun (`verify`) | Tidak dikirim | Tidak dikirim |
| Admin memblokir / membuka blokir | Tidak dikirim (`// Send notification` kosong) | Tidak dikirim |
| Admin "notify" | Hanya menyimpan alasan, tidak mengirim apa pun | Tidak |
| Perlu revisi | Dikirim | Dikirim (best-effort) |

`WHATSAPP_API_URL` kosong di lokal; produksi belum dicek. Jadi kalimat mockup "Kamu akan menerima pemberitahuan melalui Email/WhatsApp" **tidak benar untuk persetujuan akun** dengan kode saat ini.

## Rencana desain

- Halaman standalone memakai `layouts.guest` (tanpa sidebar/header). Blade + CSS terisolasi, tanpa dependency, tanpa build.
- Panel gelap maks 1000px, radius 28px, garis dan glow oranye; logo; ilustrasi clipboard (SVG inline); judul "Akun Dalam Proses **Verifikasi**"; deskripsi; tiga tahap; kartu notifikasi; badge status dari database; ucapan terima kasih; tombol "Kembali ke Website" berikon Home.
- Mobile: satu kolom, tombol selebar panel, tanpa scroll horizontal.
- Status lain tetap memakai panel yang sama:
  - `needs_revision`: daftar perbaikan, Update Profile, dan Submit for Re-review dipertahankan.
  - `blocked`: badge merah dan alasan; tanpa tahapan "sedang diverifikasi".
- Pesan sukses/gagal dari kirim ulang revisi tetap ditampilkan.
- Bahasa Indonesia default (seperti halaman verifikasi), pemilih bahasa tetap ada.
- URL website lewat `config/app.php` (`website_url` dari env `WEBSITE_URL`).

## File

- `resources/views/customer/pending.blade.php`
- `resources/lang/id.json`
- `config/app.php`, `.env.example` (URL website)
- `public/images/soundfresh-account-pending-bg.webp` (baru, bila latar diberikan)
- `app/Http/Controllers/HomeController.php` (hanya untuk default Bahasa Indonesia)
- `tests/Feature/AccountPendingPageTest.php` (baru)

Route, middleware, database, dan alur status tidak diubah.

## Keputusan yang diperlukan

1. **URL website utama** untuk tombol.
2. **Teks notifikasi:** (a) netral, tanpa janji yang tidak didukung — disarankan; atau (b) tambahkan email + WhatsApp saat akun disetujui (perubahan backend), lalu pakai teks mockup.
3. **Logout:** mockup tidak punya. Tanpa itu pengguna tetap login (berisiko di komputer bersama). Disarankan tautan "Keluar" kecil di bawah tombol.
4. **Latar:** kirim gambar studio bersih, atau pakai latar konser halaman verifikasi.

## Rencana uji

Pending melihat halaman; status dari database; verified dialihkan; blocked dan needs_revision menampilkan isinya; tombol menuju URL yang dikonfigurasi, bukan login; tanpa sidebar; cek 1920, 1440, 1366, 1024, 768, 390, 360; database uji terpisah.

## Implementasi

Disetujui: email dan WhatsApp untuk semua perubahan status; URL `https://www.soundfresh.id`.
Dipakai tanpa keputusan terpisah: tautan "Logout" kecil dipertahankan, latar memakai gambar studio kiriman pengguna (`public/images/soundfresh-account-pending-bg.webp`).
Notifikasi baru `StatusChanged` (aktif, diblokir, blokir dibuka, dikirim ulang); perlu revisi tetap `NeedsRevision`.
Cadangan di `docs/backups/pending/`. Belum di-commit atau di-deploy.
