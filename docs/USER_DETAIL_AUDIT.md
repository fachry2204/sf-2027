# Audit: Detail Pengguna (`/admin/users/{id}`)

Berkas: `resources/views/admin/user/show.blade.php`, `partials/revision.blade.php`, `UserController@show`.
Mockup: `docs/mockups/user-detail.html`. Belum ada kode aplikasi yang diubah.

## Masalah tampilan
- Gaya dikunci ke warna gelap; di tema terang kotak dokumen tetap hitam dan teksnya tak terbaca.
- Susunan tombol berbeda antara status Menunggu (dropdown) dan status lain (deretan tombol).
- Data ditampilkan sebagai tabel panjang; fitur berupa daftar teks plus tautan Enable/Disable.
- Dokumen wajib yang belum diunggah tidak ditampilkan sama sekali.
- Sebagian teks belum diterjemahkan (Personal/Company, "uploaded").

## Temuan bug dari membaca kode (belum diuji, belum diperbaiki)
1. Hapus kontrak langsung terkirim tanpa konfirmasi.
2. Jendela "Impersonate" hanya dibuat untuk akun yang tidak diblokir dan punya izin `manage-user-status`; di luar itu tombolnya tidak membuka apa pun.
3. Akun tanpa nomor telepon: `$user->profile->phone[0]` memicu error, halaman gagal dibuka.
4. Struktur HTML jendela Notify/Block memiliki penutup `</div>` berlebih.

## Usulan desain
Kepala profil dengan aksi utama sesuai status dan menu "Lainnya"; spanduk status; tab Ringkasan / Dokumen / Kontrak; fitur sebagai saklar (konfirmasi tetap ada).

Tambahan yang perlu persetujuan: tanggal daftar, peringatan KTP duplikat (logika di controller).

Tidak berubah: route, izin, aksi, jendela konfirmasi, database.
