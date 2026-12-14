# CRM: audit dan rekomendasi (14 Des 2026)

Status: **menunggu persetujuan**. Belum ada kode aplikasi yang diubah.
Mockup: [docs/mockups/crm.html](mockups/crm.html) (data di dalamnya contoh).

## Yang sudah ada dan dipakai ulang

| Kebutuhan | Sudah ada |
|---|---|
| Kotak masuk WhatsApp | CS Online: `CsInbox`, `app/Models/Cs/`, webhook MPWA, tugaskan, prioritas, template, catatan aktivitas |
| Data artis/label | `users` + `user_profiles` (status verifikasi, fitur, kontrak) |
| Konteks pekerjaan | rilis, publishing, kontrak, settlement, transaksi |
| Kirim massal | Broadcast dan Announcement |
| AI | `GeminiService` (kunci API diatur di Settings) |
| Pemisah area | `app/Support/Workspace.php` (Admin dan Artis) |

## Rancangan menu

Tombol di atas sidebar menjadi **Admin | CRM | Artis**. CRM punya sidebar sendiri dan alamat `/crm/...`.

- Dashboard CRM
- Chat, dipisah per kanal: **WhatsApp** (CS Online yang dipindah), **Instagram DM**, **Web Chat**
- Kontak (artis dan label)
- Tiket
- Basis Pengetahuan
- AI Asisten
- Pengaturan CRM (template, jam kerja, SLA)

Siaran (Broadcast) tetap di Admin (diputuskan 14 Des).

**Akses (diputuskan 14 Des):** semua staff (setiap akun yang punya peran) bisa membuka CRM. Tidak perlu izin baru; `manage-cs` tidak lagi dipakai untuk membuka chat.
**Royalti:** staff CS boleh melihat angka royalti artis di CRM (hanya lihat). AI tetap tidak mengirim nominal royalti atau data rekening.
Alamat lama `admin/cs-online` dialihkan ke `crm/inbox`. Webhook MPWA tidak berubah.

## Fitur, urut prioritas

### Tahap 1: pindah dan layani lebih cepat (tanpa AI)
1. Workspace CRM + pindahkan CS Online menjadi Inbox.
2. Status percakapan: Baru, Ditangani, Menunggu artis, Selesai. Sekarang belum ada tanda "selesai", jadi antrean tidak pernah bersih.
3. Kategori masalah: Rilis, Royalti, Publishing, Kontrak, Akun/Verifikasi, Lainnya.
4. Catatan internal (hanya terlihat staff).
5. Kontak 360: profil, rilis, kontrak, settlement, riwayat percakapan dalam satu layar. Angka royalti tampil untuk semua staff.
6. Dashboard: menunggu dibalas, rata-rata waktu balas pertama, selesai hari ini, lewat batas waktu, beban per staff.
7. Balasan cepat (template) bisa diedit dari layar, bukan dari file config.

### Tahap 2: rapi dan terukur
8. Tiket untuk masalah yang butuh lebih dari sekali balas (takedown, klaim hak cipta, salah royalti), dengan batas waktu.
9. Basis Pengetahuan (FAQ: lama review rilis, jadwal royalti, syarat verifikasi). Ini bahan wajib untuk AI.
10. Jam kerja dan pesan otomatis di luar jam.
11. Penilaian kepuasan setelah percakapan ditutup (balas 1 sampai 5).
12. Tag dan segmen artis (baru, aktif, tidak aktif, label).

Status 14 Des: nomor 8 sampai 12 dan Web Chat di dashboard artis sudah dibuat. Belum: Web Chat untuk tamu di situs publik, Instagram DM dan Komentar IG (menunggu akun dan aplikasi Meta).

### Tahap 3: AI
13. **Draf balasan** (staff membaca, mengubah, lalu kirim).
14. Ringkasan percakapan dan saran kategori/prioritas.
15. **Auto-reply** untuk kategori aman saja.

### Kanal chat

| Kanal | Kondisi sekarang | Yang dibutuhkan |
|---|---|---|
| WhatsApp | sudah berjalan (MPWA) | tinggal dipindah, masuk Tahap 1 |
| Web Chat | belum ada | widget chat di dashboard artis dan situs; usul Tahap 2 |
| Instagram DM | belum ada | akun Instagram Business/Creator, aplikasi Meta yang lolos review, webhook; usul Tahap 2 |

Instagram hanya boleh dibalas 24 jam setelah pesan terakhir pengguna (staff sampai 7 hari). Akun Instagram dan tamu web tidak otomatis cocok dengan akun artis, jadi ditautkan manual oleh staff; data akun tidak tampil sebelum tertaut. `cs_conversations` perlu kolom kanal, dengan identitas unik per kanal (sekarang hanya nomor HP).

### Komentar Instagram (diminta 14 Des)

Menu **Komentar IG**: daftar komentar dari postingan akun SoundFresh, saringan belum dibalas / perlu staff / sudah dibalas / disembunyikan, **link konten** (membuka postingan atau Reels asalnya di Instagram, diambil dari permalink yang diberikan Instagram), tombol Balas, Balas lewat DM, Sembunyikan, Hapus. Spam ditandai. AI hanya membuat draf; komentar publik tidak dibalas otomatis. Soal akun atau uang dipindah ke DM.
Butuh sambungan Instagram yang sama dengan DM (akun Business/Creator, aplikasi Meta lolos review dengan izin komentar, webhook), jadi dikerjakan bersama DM di Tahap 2. Menu belum dipasang di aplikasi sebelum sambungannya ada.

### Tahap 4: nanti, bila perlu
Kanal email, pengingat proaktif (kontrak habis, revisi rilis belum dikerjakan).

## AI auto-reply dan alih ke staff

Tiga mode, bisa dipilih per kategori: **Mati**, **Draf** (awal), **Otomatis**.

Alur: pesan masuk → tentukan kategori → ambil jawaban hanya dari Basis Pengetahuan dan data milik artis itu → nilai keyakinan → kirim atau alihkan.

**Langsung dialihkan ke staff** bila:
- artis minta bicara dengan manusia;
- soal uang (royalti, settlement, rekening), hukum, kontrak, klaim hak cipta, takedown, ganti data akun;
- jawaban tidak ada di Basis Pengetahuan atau keyakinan AI di bawah ambang;
- artis terlihat kesal, atau bertanya hal yang sama dua kali;
- nomor tidak cocok dengan akun mana pun dan menanyakan data akun.

Saat dialihkan: AI berhenti untuk percakapan itu, percakapan masuk antrean "Perlu staff" dengan ringkasan, dan artis mendapat pesan bahwa tim akan membalas. Begitu staff membalas, AI tetap diam sampai percakapan ditutup.

**Pengaman:**
- AI tidak boleh mengubah data apa pun; hanya membaca.
- Isi pesan artis diperlakukan sebagai data, bukan perintah.
- Data hanya milik akun yang nomornya cocok. Pencocokan nomor HP bukan bukti identitas kuat, jadi nominal royalti dan rekening tidak pernah dikirim lewat AI.
- Balasan AI diberi tanda di Inbox dan disebut sebagai asisten otomatis kepada artis.
- Batas jumlah balasan otomatis per percakapan, tombol matikan AI untuk semua, dan log setiap jawaban.
- Isi percakapan dikirim ke Google Gemini. Sebutkan di kebijakan privasi sebelum diaktifkan.

## Perkiraan perubahan data (baru dikerjakan setelah disetujui)

- `cs_conversations`: tambah status, kategori, mode AI, waktu balas pertama, waktu selesai.
- `cs_messages`: tanda dikirim AI, dan catatan internal.
- Tabel baru: tiket, artikel pengetahuan, template, log AI.

## Keputusan

1. Akses CRM: semua staff.
2. Broadcast: tetap di Admin.
3. Angka royalti: staff boleh melihat.

Menunggu perintah untuk mulai Tahap 1.
