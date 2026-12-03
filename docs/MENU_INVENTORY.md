# Menu Inventory

Sumber: `resources/views/layouts/sidebar.blade.php`. Urutan di tabel sama dengan urutan di aplikasi. Struktur ini sumber kebenaran; mockup hanya acuan visual.

## Sidebar

Area A tampil untuk akun dengan profile (gate `customer`), area B untuk akun dengan role (gate `admin`). Akun yang punya keduanya melihat A lalu B.

| No | Group | Menu | Submenu | URL | Route name | Permission / kondisi | Icon |
|---|---|---|---|---|---|---|---|
| A1 | Home | Overview | - | /overview | home | customer | material: home |
| A2 | Home | My Profile | - | /profile | profile | customer | material: person |
| A3 | Home | My Contracts | - | /contracts | profile.contracts | customer + customer.verified | material: handshake |
| A4 | Home | Analytics & Earnings | Analytics | /analytics | analytics.index | customer + customer.verified | finance_mode / analytics |
| A4 | Home | Analytics & Earnings | My Earnings | /earnings | home.earnings | customer + customer.verified | paid |
| A5 | Home | My Transactions | - | /transactions | settlements.index | customer + customer.verified | payments |
| A6 | Activity | Releases | - | /v2/releases | v2.release.index | + profile.feature_aggregator | music_note |
| A7 | Activity | Publishing | - | /v2/publishing | v2.publishing.index | + profile.feature_publishing | captive_portal |
| A8 | Activity | MCN | - | /mcn | mcn.index | + profile.feature_mcn | live_tv |
| A9 | Help & Support | FAQs | - | eksternal | (env FAQS_URL) | customer.verified + env diisi | help |
| B1 | Administrative Tools | Admin Home | - | /admin | admin.home | admin | admin_panel_settings |
| B2 | Administrative Tools | Aggregator | All Releases | /v2/admin/releases | v2.admin.release.index | admin + view-releases | all_inclusive |
| B2 | Administrative Tools | Aggregator | Contracts | /admin/releases/contract | admin.releases.contract.index | + view-contracts | handshake |
| B2 | Administrative Tools | Aggregator | Reporting | /admin/releases/reporting | admin.releases.reporting.index | + view-reporting | receipt_long |
| B2 | Administrative Tools | Aggregator | Transactions | /admin/releases/transaction | admin.releases.settlement.index | + view-transactions | payments |
| B3 | Administrative Tools | Publishing | All Publishing | /v2/admin/publishing | v2.admin.publishing.index | admin + view-publishing | all_inclusive |
| B3 | Administrative Tools | Publishing | Contracts | /admin/publishing/contract | admin.publishing.contract.index | + view-contracts | handshake |
| B3 | Administrative Tools | Publishing | Reporting (badge TBA) | /admin/publishing/reporting | admin.publishing.reporting.index | + view-reporting | receipt_long |
| B3 | Administrative Tools | Publishing | Transactions (badge TBA) | /admin/publishing/transaction | admin.publishing.settlement.index | + view-transactions | payments |
| B4 | Administrative Tools | User Management | - | /admin/users | admin.users.index | admin + view-users | group |
| B5 | Administrative Tools | Broadcast Message | - | /admin/broadcast | admin.broadcast.index | admin + broadcast | campaign |
| B6 | Administrative Tools | Announcements | - | /admin/announcement | admin.announcement.index | admin + broadcast | pinboard |
| B7 | Administrative Tools | Logging | - | /admin/logactivity | admin.logactivity.index | admin + view-logging | history |
| B8 | Server Management | Automation Status | - | /admin/automation | admin.automation.index | manage-automation | automation |
| B9 | Server Management | Admin Roles and Permissions | - | /admin/user-roles | admin.user-roles.index | view-roles | groups |

Nesting: hanya Analytics & Earnings, Aggregator, dan Publishing (admin) yang punya submenu (satu tingkat, MetisMenu `has-arrow` + `mm-collapse`).
Item "Support Ticket" ada di kode tetapi dikomentari.

Active state: MetisMenu di `resources/js/main.js` mencocokkan URL, lalu memberi `mm-active` pada link dan induknya (`mm-show` pada submenu).

## Top navigation (`layouts/topbar.blade.php`, kiri ke kanan)

| Elemen | Fungsi | Kondisi |
|---|---|---|
| Tombol menu | toggle sidebar (`body.toggled`, tidak disimpan) | semua |
| Form "Cari…" | cari rilis (`/v2/admin/releases?q=`) | admin + view-releases. **Belum di-commit, ditambahkan sesi sebelumnya** |
| Language | dropdown English / Bahasa Indonesia (`locale.update`) | semua, juga di halaman guest |
| Theme | tombol `#mode-switcher`, `localStorage.theme`, default dark | semua |
| Notifikasi | dropdown 10 notifikasi belum dibaca, tandai semua dibaca, All Notifications (`notifications.index`) | semua |
| Avatar | link ke `profile` (bukan dropdown) | semua |
| Logout | form POST `logout` | semua |
| Banner impersonate | tombol berhenti (`admin.impersonate.stop`) | saat impersonate |

Tidak ada: tombol Help, nama/role pengguna, dropdown profil.

## Navigasi mobile

Sidebar yang sama tampil sebagai drawer (tombol menu dan tombol tutup di header sidebar). Tidak ada bottom navigation.

## Dropdown dan navigasi di dalam halaman

Tab/pill status dipakai di daftar rilis, publishing, dan detail user. Dropdown aksi dan modal dipakai di halaman daftar/detail. Lihat `EXISTING_COMPONENTS.md`.

## Menu di mockup yang TIDAK ada di aplikasi

Katalog Musik (Single, Album/EP, Kompilasi), Artis & Label, Distribusi, Royalti & Laporan, Verifikasi & QC (badge 12), Manajemen Rilis, Tools & Integrasi, Pengaturan. Tidak akan dibuat.
