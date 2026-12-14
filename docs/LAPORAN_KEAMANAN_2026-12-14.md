# Laporan Uji Keamanan SoundFresh (14 Desember 2026)

RAHASIA. Jangan di-commit, jangan diunggah ke folder publik, jangan diteruskan ke pihak yang tidak berkepentingan.

Saat pengujian, tidak ada yang diubah. Simulasi serangan dijalankan di database uji sementara di komputer lokal (sudah dihapus). Di server hanya dilakukan pengecekan baca saja.

## Status perbaikan (14 Desember 2026, hanya newcp)

| # | Temuan | Status di newcp |
|---|--------|-----------------|
| 1 | Upload potongan lagu | **Ditutup** |
| 2 | Paket usang | **Belum** (perlu update dan pengujian tersendiri) |
| 3 | Hak Partner terlalu luas | **Ditutup**: transaksi, kontrak, dan dokumen identitas/keuangan butuh izin khusus |
| 4 | Operator memblokir Super Admin | **Ditutup** |
| 5 | Jejak kode dan error teknis ke browser | **Ditutup** di halaman pengguna; error teknis diganti pesan umum dan dicatat di log. Halaman admin Artikel dan tes Integrasi masih menampilkan pesan layanan |
| 6 | Header keamanan | **Sebagian**: CSP belum ada, X-Powered-By "PleskLin" diatur di server |
| 7 | Impersonate | **Sebagian**: tercatat di log dan tidak bisa ke akun yang lebih tinggi |
| 8 | Ganti dokumen identitas | **Dikunci** untuk akun terverifikasi (dokumen yang belum ada masih bisa ditambahkan; admin tetap bisa mengganti) |
| 9 | Hal kecil | Hanya LOG_LEVEL yang diubah |

Cms dan situs lain **tidak diubah**, jadi celah nomor 1 di cms.soundfresh.id masih terbuka.

Koreksi: temuan 5 sebelumnya menyebut "sekitar 10 tempat" mengirim stack trace. Setelah diperiksa ulang, hanya **satu** (`ReleasesController::submit`); sisanya hanya menulis ke log.

## Ringkasan (kondisi sebelum perbaikan)

| # | Temuan | Tingkat | Bukti |
|---|--------|---------|-------|
| 1 | Upload potongan lagu lama bisa menulis file di mana saja di server | **KRITIS** | Terbukti di lokal; kode yang sama ada di cms.soundfresh.id |
| 2 | Paket pihak ketiga punya celah yang sudah diumumkan | **TINGGI** | `composer audit` di server |
| 3 | Role Partner (hanya "lihat rilis") bisa melihat keuangan dan membuka KTP anggota | **TINGGI** | Terbukti di lokal |
| 4 | Operator bisa memblokir akun Super Admin | **TINGGI** | Terbukti di lokal |
| 5 | Pesan error mentah dan jejak kode dikirim ke browser | SEDANG | Dari kode |
| 6 | Header keamanan browser belum dipasang | SEDANG | Dicek di newcp |
| 7 | Impersonate tanpa batas target dan tanpa catatan log | SEDANG | Dari kode |
| 8 | Akun terverifikasi masih bisa mengganti dokumen identitas | SEDANG | Dari kode |
| 9 | Hal kecil (password, log, file PHP ganda, npm) | RENDAH | Kode dan server |

## Jawaban: bisakah user biasa melihat atau memakai menu admin?

**Tidak.** Diuji dengan akun anggota terverifikasi dan tamu terhadap 206 permintaan ke semua route admin:

- Anggota: 204 ditolak (403), 2 tidak ditemukan (404). Tidak ada yang berhasil.
- Tamu: 204 diarahkan ke login, 2 tidak ditemukan (404).
- Halaman anggota (Overview, Profile, Earnings, Transactions, Analytics, Releases, Publishing, Notification): **0 link menu admin**.
- Menyisipkan `role`/`is_admin` saat mengubah profil: **tidak** mendapat role apa pun.

**Akses data anggota lain:** 24 percobaan membuka, mengubah, menghapus rilis, publishing, kontrak, file KTP, dan profil milik anggota lain. **Tidak ada yang bocor atau berubah.**

Pengecualiannya ada di temuan 1: anggota biasa tidak perlu menu admin untuk mengambil alih server.

---

## 1. KRITIS: upload potongan lagu (jalur lama)

**Apa:** route `POST /track/_ajax` (anggota terverifikasi) dan `POST /admin/releases/track/_ajax` (staf dengan view-releases, termasuk Partner) tidak memvalidasi nilai `index`. Nilai itu dipakai untuk menyusun nama file di `app/Services/FileService.php` (`chunkStore`).

**Akibat:** orang yang punya akun terverifikasi bisa menulis file apa pun, di folder mana pun yang bisa ditulis PHP, termasuk folder publik. Ini umumnya berujung pada pengambilalihan server (database, KTP, NPWP, rekening).

**Bukti:**
- Lokal: akun anggota biasa dan akun Partner berhasil menulis file di luar folder sementara. File uji hanya berisi komentar, di folder sementara.
- Server Linux (PHP 8.3): perilaku path dikonfirmasi di folder `/tmp` yang langsung dihapus. Tidak dicoba lewat website.
- Jalur versi baru (`/v2/session/tracks/chunk`) **aman** (ditolak 422).

**Lokasi terdampak (dari kode di server):**
- `newcp.soundfresh.id`: route lama ada.
- **`cms.soundfresh.id` (situs produksi aktif):** route lama ada dan `FileService` di sana **tidak punya penyaring nama file sama sekali**, jadi lebih parah. Tidak diuji langsung.
- `dev.soundfresh.id`: kode sama.

**Tanda penyusupan:** tidak ditemukan file PHP asing di folder `public` dan `storage/app` situs-situs tersebut. Ini pemeriksaan terbatas, bukan forensik. Log `dev` berisi 78 permintaan ke jalur ini (isi permintaan tidak tercatat, kemungkinan upload biasa).

**Saran:** validasi `index` sebagai angka (satu tempat, di `FileService::chunkStore`), pasang penyaring nama file di cms, atau matikan route lama. Lakukan secepatnya.

## 2. TINGGI: paket usang

`composer audit` pada `composer.lock` newcp melaporkan lebih dari 140 peringatan, di antaranya:

- **Critical** `laravel/framework`: Token-based API guard auth bypass (perlu dicek apakah guard itu dipakai).
- **Critical** `phpoffice/phpspreadsheet`: SSRF/RCE di `IOFactory::load` bila nama file dikendalikan pengguna. Aplikasi ini mengunggah laporan Excel, jadi perlu diperiksa.
- High: `laravel/framework` (CRLF di aturan email, DoS JSON), `league/commonmark`, `james-heinrich/getid3` (memproses file lagu unggahan), `symfony/*`, `guzzlehttp/guzzle`.

Belum diuji apakah masing-masing bisa dieksploitasi di aplikasi ini. **Saran:** update paket di salinan uji, jalankan seluruh tes, baru pasang.

## 3. TINGGI: hak staf terlalu luas

Role **Partner** ("View releases" saja):
- Melihat halaman Transaksi beserta nama dan nominal anggota, serta bisa mengekspornya.
- Mengekspor seluruh rilis dan track.
- Membuka **file KTP** anggota bila punya link filenya (hasil uji: 200). Aturannya: semua akun yang punya role apa pun boleh membuka file.
- Ikut bisa memakai celah nomor 1.

Total 28 dari 206 route admin terjangkau. Role **Finance** punya izin transaksi tetapi **tidak** bisa membuka halaman Transaksi (salah atur, bukan celah).

**Saran:** tambahkan izin `view-transactions` pada route Transaksi dan Kontrak, dan batasi file identitas ke `view-users`.

## 4. TINGGI: Operator bisa memblokir Super Admin

Tidak ada pemeriksaan peringkat target. Terbukti: status Super Admin berubah menjadi `blocked`. Route edit profil, verifikasi, revisi, dan fitur memakai pola yang sama (hasil edit profil tidak terbukti karena validasi form; dari kode, tidak ada penjagaan).

Yang **tidak** berhasil: Operator memberi dirinya role Super Admin.

**Saran:** tolak aksi staf terhadap akun yang rolenya lebih tinggi.

## 5. SEDANG: error bocor ke browser

- Satu tempat mengirim **stack trace** dalam jawaban JSON kepada anggota (`ReleasesController::submit`).
- Sekitar 120 tempat mengirim pesan exception mentah (bisa memuat nama tabel atau path).

`APP_DEBUG=false` sudah benar, tetapi tidak melindungi dari ini karena dikirim sengaja oleh kode.

## 6. SEDANG: header keamanan

Belum ada `Strict-Transport-Security`, `X-Frame-Options`/`frame-ancestors`, `X-Content-Type-Options`, `Content-Security-Policy`, `Referrer-Policy`. `X-Powered-By` menampilkan versi PHP.

## 7. SEDANG: impersonate

Staf dengan `impersonate-users` bisa memakai akun siapa pun, termasuk Super Admin, di halaman anggota (lihat dan ubah data). Hak admin **tidak** ikut naik. Mulai dan berhenti impersonate tidak dicatat di log.

## 8. SEDANG: dokumen identitas

`ProfileController::update_identity` tidak memeriksa status akun, jadi akun yang sudah diverifikasi bisa mengganti KTP, NPWP, atau tanda tangan tanpa peninjauan ulang. Dari pembacaan kode; uji otomatis terhenti karena data gambar tiruan.

## 9. RENDAH

- Password minimal 8 karakter tanpa syarat lain.
- `LOG_LEVEL=debug` di produksi.
- `front.php`, `front-controller.php`, `sf-entry.php`, `sf-router.php` di `public` adalah pintu masuk ganda ke aplikasi; sebaiknya tinggal `index.php`.
- npm: `source-map-js` (high, hanya alat build).

## Yang sudah baik

- Semua route admin berizin; anggota dan tamu tertolak.
- Data antar anggota terpisah.
- `.env`, `.git`, `composer.json`, log, dan cadangan **tidak** bisa diunduh (404). `.env` berizin 640.
- HTTPS dipaksa; cookie sesi `Secure`, `HttpOnly`, `SameSite=Lax`.
- `APP_ENV=production`, `APP_DEBUG=false`.
- Login dibatasi (bawaan Laravel), pendaftaran dan halaman publik diberi throttle.
- Link file memakai tanda tangan HMAC dan wajib login.
- Isi artikel tidak menjalankan HTML mentah.

## Urutan perbaikan yang disarankan

1. Temuan 1 di **cms** dan newcp (hari ini).
2. Ganti password admin dan periksa daftar akun terverifikasi yang tidak dikenal.
3. Temuan 3 dan 4.
4. Temuan 2 (update paket, perlu pengujian).
5. Temuan 5 sampai 9.

## Yang tidak diuji

- `soundfresh.id` (WordPress), `submit`, `original`, dan aplikasi `nodecrm`.
- Keamanan server (SSH, firewall, Plesk, MySQL, cadangan).
- Brute force, DoS, dan beban.
- Uji XSS/CSRF menyeluruh di semua form.
- Login ke akun asli di server: tidak dilakukan.
- Role dan izin di database asli; uji memakai role bawaan dari seeder. Kalau role di server sudah diubah, hasil temuan 3 dan 4 bisa berbeda.
