# Design System Proposal — Phase 2

Status: **WAITING FOR USER APPROVAL — PHASE 2 DESIGN SYSTEM**. Belum ada kode aplikasi yang diubah.

Contoh penerapan: `design-mockup/design-system.html` (terang dan gelap berdampingan).
Acuan: tiga mockup di `D:\DMSV\Soundfresh\Design web 2027`.

## Color tokens

| Token | Light | Dark |
|---|---|---|
| `--bg` | #F5F7FA | #111318 |
| `--surface` | #FFFFFF | #191C23 |
| `--side` | #FFFFFF | #15171D |
| `--border` | #E5E9F0 | #292D36 |
| `--text` | #111827 | #F8FAFC |
| `--muted` | #566377 | #9CA3AF |
| `--accent-text` (link/teks oranye) | #C2410C | #FF8A3D |

Brand: `--sf-orange` #FF6B00, `--sf-orange-2` #FF8A00, `--sf-red` #F04424.
`--sf-gradient`: 100deg, #FF8A00 → #FF6B00 55% → #F04424. Dipakai hanya pada tombol utama, menu aktif, tab aktif, banner, dan ikon KPI.

Status (latar / teks): success, warning, danger memakai pasangan lembut, bukan teks putih.

## Kontras (dihitung)

| Pasangan | Rasio | Hasil |
|---|---|---|
| Putih di #FF6B00 / #FF8A00 / #F04424 | 2.86 / 2.36 / 3.78 | Gagal AA |
| #111827 di #FF6B00 / #FF8A00 / #F04424 | 6.21 / 7.51 / 4.69 | Lulus |
| #64748B di #F5F7FA (warna brief) | 4.43 | Gagal tipis, diganti #566377 (5.68) |
| Putih di #16A34A (success brief) | 3.30 | Tidak dipakai untuk teks |
| Status lembut, kedua tema | 5.30 – 10.47 | Lulus |

## Penyimpangan dari mockup yang perlu Anda putuskan

1. **Teks di atas oranye.** Mockup memakai putih (2.86:1, sulit dibaca). Usul: teks gelap #111827. Alternatif: putih di #C2410C (5.18:1), warnanya lebih tua dari mockup.
2. **Dark mode.** Brief menulis #111318 / #191C23 (abu gelap agak kebiruan). Sebelumnya Anda meminta gelap hitam, bukan biru. Usul: ikuti brief; alternatif hitam netral #0A0A0A / #121212.

## Typography

Inter (Google Fonts, sudah memakai CDN yang sama untuk font sekarang), fallback Noto Sans. Alternatif tanpa perubahan: tetap Noto Sans.

| Peran | Ukuran / line-height | Weight |
|---|---|---|
| Display (sapaan) | 32/40 | 800 |
| H1 halaman | 24/32 | 800 |
| H2 panel | 18/26 | 700 |
| Body | 14/22 | 400 |
| Label, tabel | 13/20 | 600 |
| Caption | 12/16 | 500 (minimum) |

## Spacing, radius, shadow

- Spacing: 4, 8, 12, 16, 24, 32.
- Radius: 8 (kecil), 12 (tombol, input), 16 (kartu), 22 (login card, banner).
- Shadow light: `0 4px 16px rgba(17,24,39,.06)`. Dark: `0 6px 20px rgba(0,0,0,.35)`.
- Target sentuh minimal 44px.

## Icon

Tetap Material Icons Outlined / Symbols agar mapping icon menu tidak berubah. Tidak ada library baru. Emoji tidak dipakai sebagai ikon (emoji 👋 di sapaan mockup: tampilkan hanya jika Anda mau).

## Komponen

| Komponen | Aturan | Diterapkan ke |
|---|---|---|
| Button | primary (gradient), secondary, ghost, danger, disabled; tinggi 44 | `.btn*` Bootstrap, `ui.tsx` |
| Input, select, textarea | tinggi 44, radius 12, label terlihat, error di bawah field | `.form-control`, `.form-select`, Select2 |
| Checkbox, radio, switch | accent oranye, 20px | `.form-check-input` |
| Card | surface, border, radius 16 | `.card` dan panel dashboard |
| Table | header muted 12px, baris dipisah garis, scroll horizontal di mobile | `.table`, DataTables |
| Badge, status | pill lembut ok/warn/bad | `components/badge-*` |
| Modal, drawer | surface, radius 16, tombol utama di kanan | `.modal`, `.offcanvas` |
| Dropdown | surface, border, radius 12 | `.dropdown-menu` |
| Tabs | segmented pill | `.nav-pills` |
| Navigation | tinggi item 44, aktif gradient, submenu indent 44; struktur menu tidak berubah | `layouts/sidebar`, `topbar` |
| Loading, empty, error | skeleton; kalimat arahan; pesan error + tindakan | semua daftar |

## Theme

Mekanisme yang ada dipertahankan: `html[data-bs-theme]`, tombol di topbar, `localStorage.theme`, default dark. Token dipetakan ke variabel Bootstrap (`--bs-body-bg`, `--bs-primary`, dan seterusnya) dalam satu file, menggantikan override `!important` secara bertahap per modul.

## File yang akan terdampak saat implementasi (belum diubah)

`public/build/css/sf-reference.css` (menjadi file token), `layouts/head-css.blade.php`, lalu file per modul sesuai `REDESIGN_ROADMAP.md`. `main.js` untuk theme tidak perlu diubah.

## Belum tersedia

File logo resmi terpisah, foto headphone, logo platform streaming. Tanpa itu login dan banner memakai logo yang ada di repository dan foto studio yang ada.
