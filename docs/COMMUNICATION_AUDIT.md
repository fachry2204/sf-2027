# Audit — menu Komunikasi (Pesan Siaran + Pengumuman)

Dua menu sidebar digabung menjadi satu "Komunikasi" (`/admin/broadcast`). Di dalamnya dua tab: Pesan Siaran dan Pengumuman, dengan penjelasan satu baris per tab.
Route, controller, izin `broadcast`, tabel, dan pengiriman tidak diubah. Dua modul tetap punya URL sendiri; tab hanya menautkan keduanya.

## Perubahan tampilan
- `admin/communication/_top.blade.php`: header + tab bersama. CSS: `public/css/sf-communication.css` (prefix `cm-`).
- Daftar pengumuman memakai gaya daftar siaran (kartu angka, status Aktif/Terjadwal/Berakhir, pencarian).
- Form buat/ubah pengumuman digabung ke `announcement/_form.blade.php` (satu sumber untuk create dan edit), dengan pratinjau langsung.
- Form buat/ubah/detail siaran: header baru, kartu, pilihan mode penerima sebagai tombol segmen. Semua id dan JS dipertahankan.
- Sidebar: satu item "Komunikasi", tetap menyala di semua halaman kedua modul.
- Cadangan file lama: `docs/backups/communication/`.

## Temuan lama (tidak diubah)
- Ringkasan menampilkan isi pengumuman dengan `{{ }}` pada `content` (cast array). Jika `content` tersimpan sebagai array, halaman Ringkasan error 500. Data yang disimpan form berupa string JSON sehingga aman; hanya terjadi bila data diisi lewat jalur lain.
- Form pengumuman memuat Quill dari CDN (`cdn.quilljs.com`); tanpa internet editor tidak muncul.
- Tombol gambar di editor menyimpan gambar base64 di database.
- Halaman detail siaran masih punya beberapa teks Inggris tetap di Blade (mis. "Sent on").

## Diuji (DB sementara)
Terang/gelap, 1280 dan 390px, daftar kedua tab, buat siaran (draft), buat pengumuman lalu buka kembali di form ubah (konten ter-load), pratinjau langsung.
Belum diuji: kirim siaran sungguhan, simpan form ubah (memakai confirm), 768/1024px, data nyata.

## Tambahan: siaran juga tampil sebagai pengumuman
Form siaran punya sakelar "Tampilkan pesan ini juga sebagai pengumuman" dengan tanggal mulai/selesai.
- Migrasi tambahan (hanya menambah 3 kolom di `broadcasts`: `show_in_announcement`, `announcement_start`, `announcement_end`); data lama tidak berubah. Perlu `php artisan migrate` saat deploy.
- Pengumuman dibuat otomatis saat siaran DIKIRIM (judul = subjek, isi = pesan), bukan saat draf disimpan. Draf yang diubah atau dihapus tidak meninggalkan pengumuman.
- Diuji: simpan draf dengan opsi, kirim (antrean database, tanpa mengirim notifikasi), pengumuman terbentuk dengan format isi yang sama seperti form pengumuman.
- Belum diuji: pengiriman notifikasi sungguhan; tampilan pengumuman hasil kiriman di Ringkasan pengguna.
