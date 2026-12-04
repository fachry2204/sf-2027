# Audit New Release (Fase 1)

Sumber: `SOUNDFRESH_ADMIN_NEW_RELEASE_7_STEP_WIZARD_CLAUDE_PROMPT.md`. Belum ada kode yang diubah. Hasil dari membaca kode; yang belum dibuktikan di aplikasi diberi tanda.

## 1. Kondisi sekarang

| | Pengguna | Admin / Staff |
|---|---|---|
| URL | `/v2/releases/create` | `/v2/admin/releases/create` |
| Komponen | `ReleaseWizard.tsx` (wizard) | `AdminReleaseForm.tsx` (satu halaman panjang, sengaja) |
| Langkah | Type, Details, Tracks (album saja), Release, Review | Semua bagian sekaligus |
| Simpan | Create/Save Draft, lalu Submit | Save release (tanpa Submit) |
| Autosave | Tidak ada, hanya peringatan sebelum keluar | Sama |

Teknologi halaman ini React 19 + Bootstrap 5 (bukan Vue/Tailwind).

## 2. Role yang nyata (database lokal)

| Role | Izin release | Padanan di berkas |
|---|---|---|
| Super Admin | semua | Admin |
| Operator | semua kecuali delete | Staff |
| Partner | view saja | tidak bisa membuat |
| Finance | tidak ada | tidak bisa membuat |
| tanpa role | milik sendiri | User |

Hak diatur oleh izin, bukan nama role: `create-releases`, `edit-releases` (pilih pemilik), `manage-releases-status` (status, aggregator, bebas aturan 14 hari).

## 3. Field dan pemetaan ke 7 langkah

W = wajib saat Submit pengguna (`ReleaseRequest`). Draft selalu longgar, kecuali `title`. Admin selalu longgar (`AdminReleaseRequest`).

| Langkah | Field | Aturan |
|---|---|---|
| 1 Admin Setup | Assign to user | W untuk admin saat membuat |
| | Status | draft, pending, review, uploading, released, rejected, revision |
| 2 Jenis | Single / Album-EP | W |
| 3 Aset | Cover art | W; JPG, tepat 3000x3000, maks 10 MB |
| | IPL | W bila versi bukan Original; PDF/JPG/PNG, maks 10 MB |
| | Full audio (per lagu) | W; WAV/FLAC, 16/24-bit |
| | TikTok reference (per lagu) | W; WAV/FLAC, maks 60 detik |
| 4 Metadata | Judul rilisan / lagu | W |
| | Bahasa judul, Genre, Version | W |
| | Subgenre | form menandai wajib; server `nullable` |
| | Record label | W |
| | ISRC | opsional |
| | Instrumental | ya/tidak |
| | Bahasa lirik, Explicit, Lirik | W bila bukan instrumental |
| 5 Kredit | Primary artist (nama, Instagram) | W; Spotify opsional |
| | Featured, Contributors, Productions | opsional; bila diisi harus lengkap |
| | Songwriters / split sheet | W; total 100%, nama dan email unik, harus ada lirik dan komposer (instrumental: komposer) |
| 6 Jadwal | Pernah dirilis | ya/tidak |
| | Tanggal rilis asli, UPC | W bila pernah dirilis |
| | Tanggal rilis | W; pengguna minimal 14 hari, pemegang `manage-releases-status` bebas |
| | Pre-release TikTok/YT Music | opsional; 1 sampai 7 hari sebelum rilis |
| 7 Review | ringkasan semua | |

Album: langkah 3 sampai 5 berulang per lagu. Pada kode sekarang audio dan kredit satu paket per lagu, jadi memisahkannya ke langkah berbeda berarti pengguna memilih lagu dua sampai tiga kali. Usulan: untuk album, langkah 3 hanya sampul dan IPL; audio, metadata, dan kredit lagu dikelola per lagu di langkah 4. Untuk single mengikuti berkas.

## 4. API

- Form: `GET /v2/session/[admin/]releases/form`
- Simpan: `POST` / `PUT /v2/session/[admin/]releases[/{id}]`
- Submit (pengguna saja): `POST /v2/session/releases/{id}/submit`
- Audio diunggah bertahap (chunk) lalu digabung.

## 5. Temuan dan celah

1. **Keamanan (dari membaca kode, belum diuji).** `ReleaseController::update` (jalur pengguna) memakai `status` kiriman browser apa adanya dan menyimpannya (`ReleaseService::store`). Pemilik draft kemungkinan bisa mengubah status rilisannya sendiri, mis. langsung `released`. Perlu diuji dan diperbaiki terpisah.
2. Pemilik rilisan pengguna sudah ditentukan server. Sesuai berkas.
3. Admin tidak punya validasi wajib sama sekali, jadi rilisan bisa disimpan berstatus Published walau data kosong. "Override per field beserta alasan" belum ada mekanismenya.
4. Teks halaman menyebut TikTok 59 detik di satu tempat dan 60 di tempat lain; server memakai 60. Sample rate tidak diperiksa server v2.
5. Pencarian split sheet menjanjikan ISRC tetapi tidak mencarinya. Nama pengguna kembar tidak bisa dibedakan di Assign to user.
6. Upload yang sedang berjalan mengunci pindah langkah; perilaku ini harus dipertahankan.
7. Komentar di kode menyatakan admin sengaja diberi satu halaman agar bebas mengubah apa pun. Wizard 7 langkah membalik keputusan itu; usulan: wizard untuk membuat baru, halaman edit admin tetap.

## 6. Perlu keputusan

1. Warna: berkas memakai `#FF7900`/`#F44324`, panduan merek yang disepakati `#ED3024`/`#FF9629`. Usulan: tetap panduan merek.
2. Wizard hanya untuk Buat Baru, atau juga Edit admin?
3. Admin boleh lanjut dan menyimpan dengan field kosong seperti sekarang (usulan: ya, dengan peringatan di Review), tanpa kolom alasan?
4. Setuju susunan album di bagian 3?
5. Temuan keamanan diperbaiki dulu?

## 7. Hasil (2026-12-04)

Keputusan pengguna: terapkan desain saja; admin memakai wizard; alur tidak diubah.

- Admin Buat Baru: wizard (Pengaturan Admin + langkah yang sama dengan pengguna). Simpan = perilaku form lama (longgar, tanpa Submit). Edit admin tetap satu halaman.
- Desain: `public/css/sf-wizard.css`, hanya wizard rilisan (admin dan pengguna). Tombol simpan/kembali/lanjut di bawah.
- Temuan 1 (keamanan) sudah diperbaiki, dengan tes `CustomerReleaseStatusTest`.
- Belum: pemecahan menjadi 7 langkah per field, redesain isi form tiap langkah, temuan 3 sampai 5.
- Susulan: langkah Detail dipecah menjadi Aset (cover dan audio) dan Metadata (detail, IPL, kredit). Album: audio per lagu tetap di langkah Lagu.
