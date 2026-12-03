# UI Audit — Phase 1

Audit saja. Tidak ada kode aplikasi yang diubah untuk dokumen ini.

## Teknologi

| Bagian | Isi |
|---|---|
| Backend | PHP ^8.2, Laravel 11.41.3, Laravel UI (auth), Sanctum; dompdf, tcpdf, phpspreadsheet, intervention/image, getid3, google/apiclient |
| Frontend | Blade, Bootstrap 5, jQuery + DataTables + MetisMenu; Vue 3; React 19 + TypeScript |
| Package manager | Composer, npm |
| Build | Vite 5: `npm run dev`, `npm run build` (output `public/build`) |
| Database | MariaDB 10.4.32, koneksi `mysql` |
| State management | Tidak ada library; React hooks/context, Alpine store di wizard lama |
| API | Endpoint web internal: DataTables, `v2/session/*` untuk React |
| Testing | PHPUnit 11 (`php artisan test`), `tests/Feature`, `tests/Unit`. Playwright tidak terpasang di repository |
| Struktur | `app/Http`, `app/Services`, `app/V2/Domains/{Aggregator,Common,Publishing}`, `routes/web/*`, `resources/{views,react,js,css}` |

## Halaman (Blade)

- **(root)** (1): notification
- **admin** (43): admin/aggregator/contract/index, admin/aggregator/create, admin/aggregator/index, admin/aggregator/reporting/index, admin/aggregator/reporting/show, admin/aggregator/settlement/index, admin/aggregator/settlement/preview, admin/aggregator/settlement/show, admin/aggregator/show, admin/aggregator/show-v2, admin/aggregator/transaction/index, admin/aggregator/transaction/preview, admin/aggregator/transaction/show, admin/aggregator/wizard-v2, admin/announcement/create, admin/announcement/edit, admin/announcement/index, admin/automation/index, admin/broadcast/create, admin/broadcast/edit, admin/broadcast/index, admin/broadcast/show, admin/contract/index, admin/index, admin/logactivity/index, admin/mcn/index, admin/publishing/contract/index, admin/publishing/create, admin/publishing/index, admin/publishing/reporting/index, admin/publishing/settlement/index, admin/publishing/show, admin/publishing/show-v2, admin/publishing/transaction/index, admin/publishing/wizard-v2, admin/release-statistics, admin/user-roles/create, admin/user-roles/edit, admin/user-roles/index, admin/user/edit, admin/user/index, admin/user/partials/revision, admin/user/show
- **auth** (8): auth/login, auth/login-redesign, auth/passwords/confirm, auth/passwords/email, auth/passwords/reset, auth/register, auth/tnc, auth/verify
- **components** (15): components/badge-publishing, components/badge-publishing-signee, components/badge-release, components/badge-reporting, components/badge-settlement, components/badge-transaction, components/page-title, components/profile, components/profile-view, components/publishing, components/publishing-migration-banner, components/publishing-signee, components/release, components/settlement, components/transaction
- **customer** (24): customer/analytic/index, customer/contracts, customer/earnings, customer/index, customer/multichannel/index, customer/pending, customer/profile, customer/profile-edit, customer/publishing/create, customer/publishing/index, customer/publishing/show, customer/publishing/show-v2, customer/publishing/songwriter/edit, customer/publishing/songwriter/index, customer/publishing/wizard, customer/releases/create, customer/releases/index, customer/releases/show, customer/releases/show-v2, customer/releases/wizard, customer/settlement/index, customer/settlement/show, customer/transaction/index, customer/transaction/show
- **errors** (4): errors/403, errors/404, errors/419, errors/500
- **guest** (3): guest/sign/invalid, guest/sign/publishing/sign, guest/sign/publishing/sign-v2
- **layouts** (10): layouts/app, layouts/common-scripts, layouts/email, layouts/footer, layouts/guest, layouts/head-css, layouts/locale-toggle, layouts/offcanvas, layouts/sidebar, layouts/topbar
- **partials** (4): partials/album-step1-fields, partials/album-track-form-fields, partials/single-step1-fields, partials/track-form-scripts
- **v2** (14): v2/publishing/admin/index, v2/publishing/customer/index, v2/publishing/partials/details, v2/publishing/partials/history, v2/publishing/partials/post-term-clause, v2/publishing/partials/round-badge, v2/publishing/partials/signee-badge, v2/publishing/partials/signing-round, v2/publishing/partials/signing-rounds, v2/publishing/partials/split-sheet, v2/publishing/partials/temporary-roster, v2/releases/admin/index, v2/releases/customer/index, v2/releases/partials/release

`auth/login-redesign` tidak dipakai route. Beberapa pasangan versi lama/v2 ada berdampingan; halaman yang dipakai harus dipastikan dari route sebelum tiap modul.

## Authentication

- `Auth::routes(['verify' => true])` + middleware no-cache; register `throttle:10,1`; CSRF bawaan.
- `LoginController::login` custom: email + password; admin ke `admin.home`, artis ke `home`.
- Impersonate lewat guard `viaRequest`. Tidak ada Google login atau login username.

## Masalah existing (didokumentasikan, TIDAK diperbaiki)

1. `POST /login` tanpa rate limiting.
2. Checkbox "Ingat saya" tidak berpengaruh (`Auth::attempt` tanpa `remember`).
3. `admin/mcn` hanya halaman placeholder (dibuat sesi sebelumnya untuk menutup error 500).
4. Banyak override CSS `!important` bertumpuk; risiko konflik saat redesign.

## Aset referensi

Folder `D:\DMSV\Soundfresh\Design web 2027`: 3 gambar (login, dashboard light, dashboard dark). **File logo resmi terpisah dan foto headphone tidak ada.** Logo yang ada di repo: `public/build/images/logo-{putih,oranges}.webp`, `logo-soundfresh-{150,full,full-white,vertical}`.

## Mockup vs aplikasi

| Mockup | Kenyataan | Perlu keputusan |
|---|---|---|
| Menu sidebar berbeda total | Lihat MENU_INVENTORY | Tidak diubah |
| Global search artis/rilis/ISRC/UPC | Hanya pencarian rilis (belum di-commit) | Pertahankan, hapus, atau perluas (butuh backend) |
| Tombol Help | Tidak ada | Tampilkan atau tidak |
| Nama + role + dropdown profil di header | Avatar link ke profil | Nama/role bisa ditampilkan; dropdown = perubahan navigasi |
| KPI Total Artis | Tidak ada master artis di dashboard | Definisi angka |
| Aksi Tambah Artis, Kampanye Rilis | Tidak ada route | Tidak dibuat |
| Login: "Email atau Username", Google | Tidak ada | Mengubah authentication; tidak dibuat |
| "100+ platform", logo platform | Tidak ada aset/data | Butuh konfirmasi klaim dan aset |
| Dashboard mockup adalah "Overview" Super Admin | Aplikasi punya Admin Home (`/admin`) dan Overview artis (`/overview`) | Halaman mana yang mengikuti mockup (usul: keduanya, mulai Admin Home) |

## Status Git

Branch `main`; tidak ada branch lain. 124 file termodifikasi dan 83 file/folder untracked, termasuk seluruh `app/V2` dan banyak migration. Sebagian sudah ada sebelum sesi ini, sebagian dari sesi ini.

**Perubahan dari sesi ini (belum di-commit):**

- UI: `sf-reference.css`, `dark-text-overrides.css`, override di `head-css`, `light-theme-overrides.css`, warna di banyak view; topbar (pencarian), Admin Home (judul, platform, donut, aksi cepat), daftar rilis admin (`?q=`).
- Non-UI: `HomeController` (data distribusi), controller DataTables (default paging/sort), `FileService`/`FileStreamer`/`FileController`/`File` (keamanan upload dan hash), validasi upload, `phpunit.xml`, `.env` `APP_DEBUG=false`, view `admin/mcn`.

Aturan prompt melarang perubahan backend tanpa izin; daftar non-UI di atas dibuat sebelum aturan ini diberikan dan menunggu keputusan Anda (pertahankan atau kembalikan).

Branch `ui-redesign` **belum dibuat**: pekerjaan yang belum di-commit akan ikut terbawa. Usul: Anda commit (atau minta saya commit) dulu sebagai titik rollback, lalu buat branch.
