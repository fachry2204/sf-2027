# Audit: Detail Transaksi (Aggregator)

Berkas: `components/settlement.blade.php` (dipakai `admin/aggregator/settlement/show`), `components/transaction.blade.php` (dipakai `admin/aggregator/transaction/show` dan `customer/transaction/show`).
Mockup: `docs/mockups/transaction-detail.html`. Belum ada kode aplikasi yang diubah.

## Masalah tampilan
- Tabel bergaris tebal, tanpa hierarki: nilai penting (total yang ditransfer) sama besar dengan baris lain.
- Kolom "Pendapatan" dan "Bagian Artis" selalu berisi angka yang sama (keduanya `$item->amount`), lalu ditambah kolom Total yang sama lagi: tiga angka identik per baris.
- Info rekening berupa tabel tanpa judul; nomor rekening sulit disalin.
- Panel "Aksi" berupa daftar tautan biasa; tidak terlihat dokumen mana yang sudah diunggah, sementara tautan unduh ada di kartu lain.
- Judul dan status terpisah dari nama penerima.

## Bug/ketidaksesuaian dari membaca kode (belum diuji, belum diperbaiki)
1. Di `settlement.blade.php`, `rowspan` nama memakai jumlah semua item, sedangkan baris yang ditampilkan hanya item bertipe `revenue`. Bila ada item `carried_over`, sel nama meluas melewati tabel.
2. Di `transaction.blade.php`, nama bulan memakai `DateTime::format('F')` sehingga selalu bahasa Inggris ("January"), tidak ikut bahasa aplikasi.
3. Tautan Unggah memakai `href="#"` dan formulir tersembunyi; setelah berhasil unggah tidak ada indikator di panel itu.

## Usulan desain
Kartu penerima dengan status, angka utama "Total pendapatan keseluruhan", tabel rincian satu kolom Jumlah (Pendapatan dan Bagian Artis digabung karena selalu sama), kartu rekening tujuan dengan tombol Salin, kartu Dokumen dengan status Sudah/Belum diunggah plus Unduh, Ganti, Unggah. Tombol "Tandai Sudah Ditransfer" tetap di kanan atas.

Perlu persetujuan: menggabungkan dua kolom yang identik, tombol Salin (JavaScript kecil), perbaikan bug 1 dan 2 (tampilan saja, tanpa ubah data).

Tidak berubah: route, izin `manage-generated-transactions`, formulir unggah, modal konfirmasi, database, angka.

Catatan cakupan: komponen transaksi artis (`transaction.blade.php`) memakai tata letak yang sama; usulannya memakai desain ini juga agar konsisten.
