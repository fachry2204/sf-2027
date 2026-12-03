# Existing Components

Sumber: pemindaian 126 file Blade (tanpa backup/vendor) dan folder React/Vue. Angka adalah jumlah file yang memakai pola.

## Layout

- `layouts/app` (aplikasi): `head-css`, `topbar`, `sidebar`, `offcanvas`, `common-scripts`, `footer`.
- `layouts/guest` (login, register), `layouts/email`.

## Komponen UI

| Komponen | File | Contoh |
|---|---|---|
| Tabel DataTables | 23 | admin/aggregator/contract/index, admin/aggregator/index, admin/aggregator/reporting/index, admin/aggregator/settlement/index |
| Tabel HTML | 51 | admin/aggregator/contract/index, admin/aggregator/index, admin/aggregator/reporting/index, admin/aggregator/reporting/show |
| Form | 61 | admin/aggregator/contract/index, admin/aggregator/create, admin/aggregator/index, admin/aggregator/reporting/index |
| Button Bootstrap | 77 | admin/aggregator/contract/index, admin/aggregator/create, admin/aggregator/index, admin/aggregator/reporting/index |
| Input / textarea | 50 | admin/aggregator/contract/index, admin/aggregator/create, admin/aggregator/reporting/index, admin/aggregator/reporting/show |
| Select | 27 | admin/aggregator/contract/index, admin/aggregator/create, admin/aggregator/reporting/index, admin/aggregator/settlement/index |
| Select2 | 6 | admin/aggregator/create, admin/aggregator/reporting/show, admin/broadcast/create, admin/broadcast/edit |
| Checkbox / radio | 19 | admin/aggregator/create, admin/aggregator/settlement/index, admin/aggregator/transaction/index, admin/broadcast/create |
| Modal | 37 | admin/aggregator/contract/index, admin/aggregator/create, admin/aggregator/reporting/index, admin/aggregator/settlement/index |
| Offcanvas (drawer) | 1 | layouts/offcanvas |
| Dropdown | 8 | admin/aggregator/show, admin/aggregator/show-v2, admin/publishing/show, admin/user/show |
| Tabs / pills | 17 | admin/aggregator/contract/index, admin/aggregator/index, admin/aggregator/reporting/index, admin/contract/index |
| Chart ApexCharts | 3 | admin/index, admin/release-statistics, customer/index |
| Chart ECharts | 2 | customer/analytic/index, customer/earnings |
| Badge / status | 55 | admin/aggregator/index, admin/aggregator/reporting/index, admin/aggregator/reporting/show, admin/aggregator/settlement/index |
| Card | 62 | admin/aggregator/contract/index, admin/aggregator/create, admin/aggregator/index, admin/aggregator/reporting/index |
| Breadcrumb / page title | 30 | admin/aggregator/create, admin/aggregator/reporting/show, admin/aggregator/settlement/preview, admin/aggregator/settlement/show |
| Pagination | 4 | admin/aggregator/index, customer/analytic/index, customer/earnings, layouts/head-css |
| Loading (spinner) | 6 | admin/aggregator/create, admin/logactivity/index, admin/user/show, components/profile |
| Empty state | 10 | admin/index, admin/mcn/index, admin/release-statistics, components/profile-view |
| Validasi error | 9 | admin/announcement/create, admin/announcement/edit, admin/broadcast/create, admin/broadcast/edit |
| Toast / alert | 45 | admin/aggregator/create, admin/aggregator/reporting/index, admin/aggregator/reporting/show, admin/aggregator/settlement/index |

Tooltip Bootstrap: tidak ditemukan.

## Blade components (`resources/views/components`)

badge-publishing, badge-publishing-signee, badge-release, badge-reporting, badge-settlement, badge-transaction, page-title, profile, profile-view, publishing, publishing-migration-banner, publishing-signee, release, settlement, transaction

## React (`resources/react`)

Wizard rilis dan publishing, form admin, komponen bersama (`shared/components`: AdminAssignmentFields, ArtistManager, DeleteConfirmModal, SearchablePicker, SongwriterManager, SongwriterRow, SplitSheetBreakdown, SplitSheetMembersTable, SplitSheetPicker, TrackCover, UploadBlockingModal, WizardStepper, ui).

## Vue (`resources/js/vue`)

AppEnhancements.vue, LoginForm.vue, RegisterWizard.vue

## CSS dan theme

- Bootstrap 5 (`public/build/css/bootstrap*.css`), `main.css`, `dark-theme.css`, `light-theme-overrides.css`, `dark-text-overrides.css`, `soundfresh*.css`, `sf-reference.css`.
- 49 file Blade punya blok `<style>` sendiri; `layouts/head-css.blade.php` berisi banyak override `!important`.
- Light/Dark: `html[data-bs-theme]`, tombol di topbar, disimpan di `localStorage`, default dark.
- Icon: Material Icons Outlined dan Material Symbols (CDN Google), Boxicons (CDN). `lucide-react` terpasang untuk React.
- Font: Noto Sans (CDN Google).
- Chart: ApexCharts dan ECharts.

## Belum diverifikasi

Tampilan visual setiap modal, state loading/error, dan halaman berparameter tidak dibuka satu per satu di browser pada audit ini.
