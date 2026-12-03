# Audit dua bahasa (Indonesia / Inggris)

Status: audit saja, belum ada kode yang diubah. Angka dari pemindaian otomatis, jadi perkiraan (ada salah hitung, mis. nama merek).

## Penyebab

1. **Teks ditulis langsung tanpa `__()`**, sehingga tidak bisa diterjemahkan:
   - Inggris: ±2.600 teks di 108 dari 143 view. Terbanyak: `admin/user/show`, `auth/tnc`, `admin/aggregator/reporting/index`, `admin/publishing/show`, `customer/publishing/create`.
   - Indonesia (tetap tampil saat memilih Inggris): ±470 teks. Terbanyak: `auth/tnc` (259, teks hukum), `customer/releases/create`, `customer/earnings`, `customer/analytic/index`, `admin/release-statistics`.
2. **Vue login dan registrasi berbahasa Indonesia tetap** (`LoginForm.vue`, `RegisterWizard.vue`, `BankSelect.vue`, `UploadCard.vue`).
3. **Bahasa bawaan tidak konsisten:** aplikasi default Inggris, tetapi Overview, Overview admin, verifikasi email, dan akun pending memaksa Indonesia bila belum memilih. Halaman login tampil Indonesia dengan tombol "EN".
4. **26 kunci `__()` belum ada terjemahan Indonesia** (revisi pengguna, konfirmasi password, notifikasi publishing dan settlement).

Belum diperiksa: wizard React (43 dari 50 file sudah memakai fungsi terjemahan, isinya belum dicek), email, pesan dari JavaScript di dalam view, pesan validasi di controller.

## Rencana

| Tahap | Isi |
|---|---|
| 1 | Bahasa bawaan satu: Indonesia di semua halaman sampai pengguna memilih; lengkapi 26 terjemahan |
| 2 | Layout, login, registrasi (perlu build Vue dengan cara aman) |
| 3 | Halaman artis |
| 4 | Aggregator admin |
| 5 | Publishing |
| 6 | Admin lain, email, notifikasi, wizard React |

Aturan: kunci ditulis dalam bahasa Inggris dan dibungkus `__()`, terjemahan di `resources/lang/id.json`. Istilah industri (Release, Track, Streams, Publishing, status rilis) tetap Inggris seperti yang sudah dipakai.

Teks syarat dan ketentuan (`auth/tnc`) tidak diterjemahkan tanpa naskah Inggris resmi dari pemilik, karena teks hukum.

## Perlu keputusan

- Bahasa bawaan: Indonesia (disarankan) atau Inggris.
- Setujui urutan tahap di atas.

Status: dilanjutkan pemilik (2026-12-04). Tahap 1 selesai (bahasa bawaan Indonesia lewat `APP_UI_LOCALE`, terjemahan yang kurang dilengkapi), belum dicek di browser. Tahap 2 dan seterusnya belum dikerjakan.
