# Registrasi: Audit (Phase 1) dan Rencana (Phase 2)

Status: **menunggu persetujuan**. Belum ada kode yang diubah. Tanggal: 2026-12-03.

## Arsitektur sekarang

| Bagian | Lokasi |
|---|---|
| View | `resources/views/auth/register.blade.php` (layout `guest`, props ke Vue) |
| Wizard 7 langkah (sudah ada) | `resources/js/vue/RegisterWizard.vue`, `resources/css/register-vue.css`, dimuat `resources/js/soundfresh.js` (Vite) |
| Submit | `POST /register` (`register`, throttle 10/menit, CSRF), `RegisterController@register`, `RegisterRequest` |
| Wilayah | `GET /regions/provinces`, `/regions/children`, `/regions/postcode` (91.599 wilayah, 83.762 kode pos) |
| Syarat | `GET /terms-and-conditions` (kebijakan privasi ada di dalamnya, tidak ada halaman terpisah) |
| Bahasa | `POST /locale` (en/id) |
| Verifikasi | `User` implements `MustVerifyEmail`; email verifikasi dikirim saat halaman verifikasi dibuka |
| OTP | tidak ada |

Data: `users` (name, email unik, password) dan `user_profiles` (nama, telepon, KTP, NPWP, NIB, `position` enum `direktur_utama|direktur`, alamat + id wilayah, rekening, `status` = pending). Dokumen disimpan privat di `storage/app/files` (tabel `filestorage`); tanda tangan dikirim sebagai data URI.

Validasi backend utama: `phone` max 20, `email` max 50, `password` min 8 + konfirmasi, `bankbranch` wajib, `npwppersonal_num` dan file NPWP wajib untuk Individu, perusahaan wajib NIB/NPWP/akta/SK, file `jpg,jpeg,png,pdf`, `signature` wajib. Tidak ada batas ukuran file di validasi (hanya PHP: 10 MB per file, 55 MB per request). Tidak ada cek KTP ganda atau cek email sebelum submit. Respons sukses hanya `{success:true}` (tanpa nomor referensi).

## Temuan yang perlu keputusan

1. **Kritis, keamanan: pengambilalihan akun.** Controller hanya menolak email yang sudah punya profil. Akun tanpa profil dilanjutkan ke `updateOrCreate`: password ditimpa lalu pendaftar langsung login sebagai akun itu. Di database lokal ada 5 akun tanpa profil dan semuanya punya role (1 Operator, 4 Partner). Siapa pun yang tahu emailnya bisa mengambil akun tersebut. Tidak diuji dengan eksploitasi; disimpulkan dari kode dan data. Usul: tolak email milik akun yang punya role (perubahan backend kecil + test).
2. **Jabatan perusahaan.** Form memakai teks bebas, kolom database hanya menerima `direktur_utama` atau `direktur`. Isian lain akan gagal saat simpan. Bisa diperbaiki di UI saja (dropdown).
3. Error 500 mengirim pesan exception mentah ke browser (backend).
4. Batas "Maksimal 5 MB" hanya di UI, tidak di server (backend).

## Selisih UI terhadap master prompt

- Font Noto Sans, warna latar kebiruan; seharusnya Plus Jakarta Sans + Inter dan hitam/charcoal.
- Sidebar belum punya "Gabung di Soundfresh", deskripsi, dan 3 keunggulan.
- Langkah 1: judul berbeda, tidak ada kartu "Pilih Jenis Akun", Individu sudah terpilih otomatis, data perusahaan ada di langkah 1 (prompt: langkah 2).
- Belum ada persentase progres, error per field, ikon mata, indikator kekuatan password.
- Dokumen: input file polos; belum ada drag and drop, nama/ukuran, preview, hapus/ganti.
- Rekening: belum ada pesan royalti dan kartu preview.
- Tinjau: tidak ada ringkasan data dan tombol Edit; isinya hanya syarat, tanda tangan, dua persetujuan.
- Tombol bahasa menimpa link "Masuk"; teks wizard tidak ikut berubah saat ganti bahasa.
- Tablet/mobile belum diuji pada audit ini.

## Konflik prompt vs aturan yang berlaku (usul: ikuti backend)

- NPWP pribadi dan cabang bank: prompt "opsional", backend wajib. Tetap wajib.
- Foto selfie, dokumen pendukung lain, marketing consent, nomor referensi, cek KTP ganda: tidak ada di backend. Tidak dibuat.
- Alamat kantor opsional memakai `address2` yang sudah ada.
- Tanda tangan dan persetujuan eMeterai tidak disebut prompt tetapi wajib. Tetap di langkah 7.
- Pemilih bank: tetap teks bebas (tidak ada daftar bank di sistem).
- Progress upload per file: tidak ada upload sementara; yang bisa hanya status saat submit.
- Ikon: tetap Material Icons (Lucide terpasang hanya versi React). Tidak ada dependency baru.

## Rencana implementasi

File diubah: `RegisterWizard.vue`, `register-vue.css`, `register.blade.php` (URL gambar/props). File baru: `resources/js/vue/register/UploadCard.vue`. Tidak ada perubahan route, database, atau nama field. State tetap di memori komponen, tanpa localStorage.

Struktur komponen suggestion di prompt (20+ file) tidak diikuti; wizard tetap satu komponen state.

Urutan: (1) layout, sidebar, font, token warna; (2) langkah 1–3; (3) langkah 4–5; (4) langkah 6–7; (5) error server dipetakan ke langkah dan field; (6) `npm run build` dan uji 1920, 1440, 1366, 768, 390, 360.

Pengujian: submit penuh hanya terhadap database terisolasi dengan notifikasi dimatikan, tidak terhadap database aplikasi.

Risiko: perubahan file Vue butuh build ulang; `soundfresh.js` juga dipakai login/dashboard. Backup ke `docs/backups/` sebelum mengubah.

## Yang belum tersedia

Mockup registrasi Langkah 1 dan 2 yang disebut prompt **tidak ada** di `D:\DMSV\Soundfresh\Design web 2027` (isinya hanya mockup dashboard dan login).
