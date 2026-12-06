# Audit: Pesan Siaran (`/admin/broadcast`)

Berkas: `resources/views/admin/broadcast/index.blade.php`, `BroadcastController@index` dan `get_data`.
Mockup: `docs/mockups/broadcast.html`. Belum ada kode aplikasi yang diubah.

## Masalah tampilan
- Gaya dikunci ke warna gelap-biru. Di tema terang, bilah judul tabel tetap hitam dan teks "Riwayat pesan" dan "Cari" nyaris tak terbaca (terlihat di tangkapan layar).
- Kartu ringkasan memakai bingkai biru yang tidak mengikuti warna merek.
- Tabel zebra berat; teks penerima "1 users (1 included)" membingungkan.

## Teks yang belum diterjemahkan (di JavaScript tabel)
- Status "Sent" dan "Sending..." ditulis tetap dalam bahasa Inggris.
- "users", "included", "excluded" dan konfirmasi hapus "Are you sure you want to delete this broadcast?" juga Inggris.
- Tanggal memakai bahasa browser ("July 15, 2026 at 01:11 PM").

## Temuan keamanan (sudah ada, belum diperbaiki)
- Subjek siaran dimasukkan ke HTML tabel tanpa di-escape. Subjek yang berisi tag HTML akan dieksekusi di browser admin. Perbaikan: escape saat render (hanya sisi tampilan).

## Usulan desain
Kartu ringkasan (ikon, angka, label), toolbar pencarian, tabel dengan avatar pembuat, penerima dua baris, status berupa chip (Terkirim hijau, Mengirim kuning, Draft abu), tanggal Indonesia, aksi Lihat / Ubah / Hapus (Ubah dan Hapus hanya untuk draft dan izin `broadcast`), tampilan kartu di ponsel.

Tidak berubah: route, izin, DataTables server-side, urutan dan pencarian. Filter status tidak dibuat karena butuh perubahan di `get_data`.

Perlu persetujuan: teks "dipilih manual" / "kecuali N akun" menggantikan "(N included/excluded)". Hanya mengubah kata, data tetap dari backend.
