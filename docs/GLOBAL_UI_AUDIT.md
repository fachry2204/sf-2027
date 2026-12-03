# Fase 1 — Audit UI seluruh aplikasi

Tanggal: 4 Desember 2026. Tidak ada kode yang diubah. Dasar: skill `soundfresh-ui`. Angka berasal dari hitungan otomatis pada file Blade (perkiraan, bukan hitungan elemen di layar).

## Teknologi tampilan

| Bagian | Teknologi |
|---|---|
| Sebagian besar halaman | Blade + Bootstrap 5, jQuery, DataTables, ApexCharts |
| Login, registrasi, sambutan | Vue 3 |
| Wizard rilis dan publishing (customer dan admin) | **React 19** (`resources/react`, 50 file `.tsx`), `index.css` kosong |
| Tema | `html[data-bs-theme]`, default gelap |
| Tailwind | tidak dipakai |

## Halaman (85 view memakai layout, plus halaman error)

| Kelompok | Halaman | Status desain |
|---|---|---|
| Autentikasi | login, register, verify, pending | **Sudah** |
| Autentikasi lain | lupa/reset/konfirmasi password, syarat dan ketentuan | Belum |
| Dashboard | Overview artis, Overview admin | **Sudah** (panel lama admin masih gaya lama) |
| Aggregator admin | All Releases | **Sudah** |
| Aggregator admin | detail rilis, wizard, Contracts, Reporting, Transactions, Settlement, statistik rilis | Belum |
| Publishing admin | daftar, detail, wizard, contract, reporting, settlement, transaction | Belum |
| Admin lain | User Management (3), Roles (3), Broadcast (4), Announcements (3), Logging, Automation, MCN, Contract | Belum |
| Artis | Releases (daftar, wizard, detail), Publishing, Songwriter | Belum |
| Artis | My Profile, profile edit, Contracts, Analytics, Earnings, Transactions, Settlement, MCN, Notification | Belum |
| Tamu | tanda tangan publishing, tautan tidak berlaku | Belum |
| Lain | 403, 404, 419, 500, email | Belum |

## Komponen

| Komponen | Kondisi |
|---|---|
| Kartu | `.card` Bootstrap, ditambah banyak kelas khusus per halaman |
| Tab | `nav-pills`/`nav-tabs` Bootstrap; Overview, All Releases, Admin/Artis punya gaya sendiri |
| Tombol | `.btn` Bootstrap dengan warna lama; halaman baru punya tombol sendiri |
| Input | `.form-control`/`.form-select`, ditimpa aturan tema |
| Tabel | DataTables dan tabel biasa |
| Grafik | ApexCharts (admin, analitik, reporting); batang dan pie 3D buatan sendiri di Overview |
| Modal, drawer, dropdown | Bootstrap; modal terbanyak di detail pengguna dan detail rilis |
| Badge status | `components/badge-*.blade.php` (6 jenis); nama status rilis sudah satu sumber di `config/release-status.php`, tetapi `badge-release` belum memakainya |
| Komponen bersama | belum ada untuk kartu, tab, tombol, atau tabel |

## Masalah yang memengaruhi rollout

1. **CSS berlapis dan saling menimpa:** `main.css`, `dark-theme.css`, `light-theme-overrides.css` (1.839 baris), blok inline `head-css` (441 baris), `sf-reference.css`, `sf-layout.css`, lalu `<style>` di tiap halaman. Halaman terberat: wizard rilis lama (134 `<style>`/`!important`), `aggregator/index`, `customer/profile`.
2. Tema terang lama **mengecat ulang berdasarkan potongan nama kelas** (`card`, `head`, `table`, `status`, dan lainnya). Ini sumber teks tak terbaca yang berulang.
3. `public/build` diabaikan git, padahal berisi file gaya tulisan tangan (`sf-reference.css`, `light-theme-overrides.css`, `main.css`, dan lain-lain). Perubahan di sana tidak tersimpan.
4. Wizard React punya gaya sendiri dan butuh build Vite terpisah. `npm run build` mengosongkan `public/build`, jadi perlu cara build yang aman sebelum disentuh.
5. Beberapa view tampak tidak terpakai (versi v1 berdampingan dengan v2, `release.blade.backup.php`). Perlu dipastikan lewat route sebelum didesain.

## Rencana Fase 2 — fondasi (belum dikerjakan)

1. Pindahkan file gaya tulisan tangan dari `public/build/css` ke `public/css` agar ikut git.
2. `public/css/sf-tokens.css`: warna brand, permukaan terang/gelap, radius, bayangan, jarak, transisi, tipografi.
3. `public/css/sf-components.css`: kartu, tab, tombol, form, tabel, badge, modal, dropdown; memakai kelas berawalan `sf-` dan variabel Bootstrap.
4. Halaman **pratinjau design system** (hanya untuk lingkungan lokal) berisi semua komponen dan statusnya di kedua tema.
5. Setelah pratinjau disetujui: pilot **Overview, All Releases, My Profile**.
6. Rollout bertahap: Aggregator → Artis → Publishing → Admin lain → autentikasi lain, error, email.

## Perlu keputusan

- Setujui Fase 2 dengan urutan di atas?
- Wizard React ikut dalam rollout, atau dikerjakan terakhir sebagai modul tersendiri? Saran: terakhir.

## Tidak diperiksa

Tampilan tiap halaman di browser, route mana yang benar-benar memakai tiap view, permission per halaman (sudah ada di `docs/ROLE_PERMISSION_INVENTORY.md`), performa, dan aksesibilitas.
