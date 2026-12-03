# Redesign Roadmap

Alur: AUDIT → REVIEW → APPROVAL → IMPLEMENTATION → TESTING → APPROVAL → modul berikutnya.

Phase 2 (setelah audit disetujui): proposal design tokens dan komponen, tanpa kode aplikasi.

| # | Modul (hanya yang ada di aplikasi) | Halaman / route utama | Area file | Risiko |
|---|---|---|---|---|
| 1 | Authentication | login, register, password/*, verify, tnc | `auth/*`, `layouts/guest`, Vue login/register | Form, CSRF, validasi |
| 2 | Layout utama | semua halaman | `layouts/{app,topbar,sidebar,head-css}`, CSS global | **Tinggi**: berdampak ke semua halaman |
| 3 | Dashboard | /admin, /overview | `admin/index`, `customer/index`, HomeController (baca) | Query laporan besar; permission `view-reporting` |
| 4 | Catalog / Release (Aggregator) | v2/releases, v2/admin/releases, admin/releases/* | `v2/releases/*`, React `release`, `admin/aggregator/*` | **Tinggi**: wizard, upload audio |
| 5 | Artist / Label | admin/users, profile | `admin/user/*`, `customer/profile*` | Data identitas, permission user. Tidak ada modul Label |
| 6 | Distribution | tidak ada modul terpisah | status rilis ada di modul 4 | - |
| 7 | Publishing | v2/publishing, admin/publishing/*, sign/* | `v2/publishing/*`, React `publishing`, `guest/sign/*` | **Tinggi**: tanda tangan, kontrak |
| 8 | Royalty dan Reports | analytics, earnings, transactions, reporting, settlement | `customer/{analytic,earnings,settlement}`, `admin/aggregator/{reporting,settlement}` | Angka uang, export |
| 9 | Verification dan QC | tidak ada modul terpisah | aksi review/verify ada di modul 4 dan 5 | - |
| 10 | Release Management | tercakup modul 4 | - | - |
| 11 | Tools / Integrations | automation, logging, broadcast, announcements | `admin/{automation,logactivity,broadcast,announcement}` | Kirim pesan massal (jangan dipicu saat tes) |
| 12 | Settings | user-roles, profile edit | `admin/user-roles/*` | Permission |

MCN dan Notifikasi dikerjakan bersama modul 5 dan 2.

## Risiko umum

- Working tree besar belum di-commit: tidak ada titik rollback yang bersih.
- CSS berlapis dengan `!important`: perubahan global bisa merusak halaman lain.
- Versi lama dan v2 berdampingan.
- Test harus memakai SQLite in-memory (sudah diatur di `phpunit.xml`, belum diverifikasi lolos) dan notifikasi harus dimatikan.
- Playwright tidak ada di repo; QA visual memakai browser pane. Perbandingan piksel tidak otomatis.

## Pengujian per modul

Navigasi, tombol, form, validasi, permission per role, state kosong/error, light/dark, desktop/tablet/mobile, konsol browser, perbandingan dengan mockup, perbandingan inventory menu dan route.
