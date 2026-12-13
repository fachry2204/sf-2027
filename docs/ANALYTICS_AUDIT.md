# Audit dan rencana: Music Analytics Dashboard

Berdasarkan `Soundfresh_Music_Analytics_Codex_Spec.md` dan isi repositori saat ini (Fase 0 pada spesifikasi). Belum ada kode yang diubah untuk spesifikasi ini.

## 1. Arsitektur yang ada

| Hal | Kondisi di repositori | Dampak pada spesifikasi |
|---|---|---|
| Backend | Laravel 11, PHP 8.2, MySQL | Sesuai |
| Frontend | Blade + Bootstrap 5. Vue hanya untuk login/registrasi, React hanya untuk wizard rilisan | Spesifikasi menyebut Vue + Tailwind + ECharts. Tidak ada Tailwind maupun library grafik. Halaman Analytics yang sudah ada memakai Blade dan grafik buatan sendiri (CSS/SVG) |
| Role | Hanya dua sisi: Admin (`Gate admin`) dan Customer/Artis. Izin lewat tabel `access_*` buatan sendiri, bukan Spatie | Role `label_admin` dan `label_staff` belum ada |
| Label | `label_name` hanya kolom teks di `report_rows`. `user_profiles.is_company` menandai perusahaan | Tidak ada entitas Label dan tidak ada relasi akun ke Label |
| Ekspor | `phpoffice/phpspreadsheet`, `dompdf`, `tcpdf` terpasang. CSV artis sudah ada | XLSX dan PDF bisa tanpa dependensi baru. Antrian (queue) belum saya periksa |
| Analytics yang sudah ada | Admin: 7 tab (`AnalyticsService`). Artis: 5 tab + insight aturan (`ArtistAnalyticsService`). Keduanya hanya-baca dan terisolasi per profil | Menjadi dasar, bukan dibuat ulang |

## 2. Data yang tersedia

- `report_rows`: platform, region (+ kode negara), label_name, artist_name, release_title, track_title, upc, isrc, release_type, sales_type, subscription_type, quantity, currency_code, net_revenue, rate, rupiah, status, relasi ke release/track/profile. Granularitas **bulanan** (`sales_month`).
- `report_aggregate_monthly/platforms/countries/artists/tracks/releases`: ringkasan per profil, kolom `quantity`, `rupiah_exact`, `client_rupiah_exact` (bagian artis), `aggregator_rupiah_exact`.
- `report_imports`: sumber, status, batch, waktu. Dasar untuk freshness.
- `settlements` + `settlement_items`: status pending / transferred / carried_over, pajak. Dasar untuk royalti dibayar dan outstanding.

## 3. Bisa dihitung sekarang atau butuh data baru

| Metrik / bagian spesifikasi | Status |
|---|---|
| Total streams, royalti (laporan), pembanding periode sebelumnya | Bisa |
| Royalti dibayar dan outstanding | Bisa, dari settlement |
| Royalti estimasi / forecast | Hanya bila riwayat cukup. Wajib berlabel "Forecast" |
| Per DSP, per negara, per artis, per rilisan, per lagu | Bisa |
| Top tracks (streams, royalti, growth) | Bisa |
| Tren harian dan mingguan | **Tidak bisa.** Data hanya bulanan. Hanya tren bulanan |
| Monthly / unique / new listeners | **Tidak ada di sumber.** Harus tampil "Data not provided by source" |
| Umur, gender, retensi, jam dengar | **Tidak ada.** Sama seperti di atas |
| Kota | Tidak ada |
| Peta dunia | Data negara ada, tetapi perlu aset peta |
| Filter Label | Hanya berdasarkan teks `label_name`. Bukan akses per label |
| Filter Tipe Rilis (Single/EP/Album) | Sebagian: `release_type` teks di laporan, `releases.type` di katalog |
| Currency | Nilai asli ada (`currency_code`, `net_revenue`, `rate`). Total tidak boleh dicampur tanpa kurs |
| Freshness, laporan terlambat | Bisa, dari `report_imports` |
| Insight aturan (trending, anomali, inaktif, DSP berubah) | Bisa. Perlu ambang volume minimum yang bisa diatur |
| Ekspor CSV/XLSX/PDF + riwayat | Bisa. Antrian dan tabel riwayat ekspor perlu tabel baru |
| Jadwal laporan | Belum ada |

## 4. Rencana bertahap (disesuaikan dengan stack)

**Fase 1: Fondasi dan Overview**
- Pakai Blade + komponen `an-*` yang sudah ada (tanpa Tailwind/Vue/ECharts), gaya mengikuti `docs/mockups/analytics-dashboard-v3.html`.
- Filter global (periode, DSP, negara, rilisan, tipe rilis) lewat satu service yang memakai batas akses lebih dulu.
- Kartu KPI dengan tooltip definisi metrik, tren bulanan, DSP, Top Tracks, negara, performa rilisan, status freshness.
- Metrik tanpa sumber tampil sebagai "Data tidak disediakan sumber", bukan angka palsu.

**Fase 2: Modul rinci**
Streaming, Royalti (dilaporkan, dibayar, outstanding terpisah), Insight Artis, Track & Rilisan, DSP, Geografi, dan Audience hanya yang ada datanya.

**Fase 3: Insight dan Laporan**
Insight aturan dengan bukti, jendela pembanding, anti-duplikat. Ekspor CSV/XLSX/PDF, riwayat, antrian.

**Fase 4: Optimasi dan QA**
Indeks, cache per cakupan akses, tes isolasi, responsif dan aksesibilitas.

## 5. Keputusan yang dibutuhkan sebelum kode

1. **Stack:** tetap Blade + CSS/SVG yang ada (disarankan), atau menambah Vue + ECharts + Tailwind (butuh persetujuan untuk dependensi dan build).
2. **Role Label:** belum ada di sistem. Dibuat sekarang (tabel dan relasi baru), atau tahap berikutnya? Sampai itu ada, hanya Admin dan Artis.
3. **Tren harian:** data hanya bulanan. Terima tren bulanan saja?
4. **Tabel baru** (riwayat ekspor, insight tersimpan): setujui hanya bila Fase 3 dikerjakan.
5. **Urutan:** mulai Fase 1 (Overview untuk Admin dan Artis, gaya v3), sisanya bertahap per modul dengan persetujuan.

Catatan: spesifikasi menyebut Spatie Permission, tetapi proyek memakai izin buatan sendiri (`access_*`). Saya ikuti yang sudah ada.
