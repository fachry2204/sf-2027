<?php

namespace Database\Seeders;

use App\Models\Article;
use Illuminate\Database\Seeder;

/** Starting articles about distribution and publishing. Never overwrites an article that was edited. */
class ArticleSeeder extends Seeder
{
    public function run(): void
    {
        // [slug, title, excerpt, body]; the picture is public/images/articles/{slug}.jpg
        $articles = [
            ['apa-itu-aggregator-musik', 'Apa Itu Aggregator Musik dan Mengapa Musisi Membutuhkannya',
                'Aggregator musik mengirim lagumu ke Spotify, Apple Music, YouTube Music, dan platform lain. Kenali cara kerjanya sebelum merilis.',
                <<<'MD'
Platform streaming besar umumnya tidak menerima unggahan langsung dari setiap musisi. Di sinilah **aggregator musik** berperan: perantara yang meneruskan rekamanmu ke banyak platform sekaligus.

## Apa yang dikerjakan aggregator

- Menerima file audio, gambar cover, dan data lagu.
- Memeriksa kelengkapan sebelum dikirim.
- Mengirim rilisan ke toko dan layanan streaming.
- Mengumpulkan laporan pemutaran dan pendapatan dari platform.

Tanpa aggregator, musisi independen harus berurusan dengan tiap platform satu per satu, dan sering kali jalurnya memang tidak tersedia untuk perorangan.

## Yang diatur aggregator dan yang tidak

Aggregator mengurus **rekaman**, yaitu hasil produksi yang bisa didengar. Hak atas **ciptaan lagunya**, yaitu lirik dan melodi, adalah urusan terpisah yang dikenal sebagai publishing. Banyak musisi baru mengira distribusi sudah mencakup keduanya, padahal belum tentu.

## Perjalanan satu lagu sampai ke pendengar

Prosesnya kurang lebih seperti ini. Kamu menyiapkan master, cover, dan data lagu, lalu mengunggahnya ke aggregator. Tim atau sistem aggregator memeriksa kelengkapannya. Setelah lolos, rilisan diteruskan ke platform tujuan, dan setiap platform memprosesnya dengan jadwalnya sendiri. Karena itu, lagu yang sama bisa muncul di satu layanan lebih dulu daripada layanan lain.

## Data lagu yang rapi sama pentingnya dengan musiknya

Platform mengenali rilisan dari datanya. Nama artis yang ditulis berbeda-beda bisa membuat lagu masuk ke profil yang salah. Judul dengan tambahan tidak perlu, seperti tahun atau kata promosi, sering diminta diperbaiki.

Dua kode yang akan sering kamu temui:

- **ISRC**, penanda untuk setiap rekaman.
- **UPC**, penanda untuk satu rilisan, baik single maupun album.

Simpan kedua kode itu. Jika suatu saat lagu dipindahkan atau laporan perlu dicocokkan, kode tersebut sangat membantu.

## Siapa yang cocok memakai aggregator

- Musisi independen yang ingin tetap memegang karyanya sendiri.
- Band yang baru merilis single pertama.
- Label kecil yang mengelola beberapa artis sekaligus.
- Produser yang merilis musik instrumental.

## Tanda yang perlu diwaspadai

Berhati-hatilah terhadap layanan yang menjanjikan jumlah pemutaran tertentu, meminta kata sandi akun pribadimu, atau tidak menjelaskan ke mana pendapatanmu pergi. Pemutaran palsu melanggar aturan platform dan bisa membuat lagu diturunkan serta pendapatannya ditahan.

## Setelah lagu tayang

Tugasmu belum selesai. Klaim profil artis di platform yang menyediakannya, periksa apakah foto dan diskografinya benar, lalu laporkan segera jika ada lagu orang lain yang menempel di profilmu. Semakin cepat diperbaiki, semakin kecil kebingungan bagi pendengar.

## Pertanyaan yang sering muncul

**Apakah hak atas lagu berpindah ke aggregator?**  
Distribusi pada dasarnya adalah izin untuk menyalurkan rekaman, bukan penyerahan kepemilikan. Namun isi setiap perjanjian bisa berbeda, jadi cari kalimat yang menyebut pengalihan hak, masa berlaku, dan wilayahnya.

**Bisakah pindah ke aggregator lain?**  
Umumnya bisa. Simpan file master, cover, ISRC, dan UPC, lalu tanyakan cara memindahkan rilisan tanpa membuat lagu muncul dua kali. Jangan menarik rilisan lama sebelum rencananya jelas, karena jumlah pemutaran dan posisi di playlist bisa terdampak.

**Berapa lama sampai lagu tayang?**  
Tergantung pemeriksaan aggregator dan proses di tiap platform. Karena tidak ada angka yang berlaku untuk semua, unggah jauh sebelum tanggal yang kamu inginkan.

**Apa yang harus dilakukan jika lagu ditolak?**  
Baca alasan penolakannya, perbaiki bagian yang disebut, lalu kirim ulang. Jika alasannya tidak jelas, minta penjelasan sebelum mengubah apa pun, supaya revisinya cukup sekali.

## Hal yang perlu dicek sebelum memilih

1. Platform tujuan apa saja yang dijangkau.
2. Bagaimana pembagian pendapatan dan kapan dibayarkan.
3. Apakah hak atas rekaman tetap milikmu.
4. Bagaimana cara menarik atau memperbarui rilisan.
5. Apakah ada biaya per rilis, biaya tahunan, atau potongan lain.

Baca syarat layanan sampai selesai. Lima pertanyaan di atas biasanya terjawab di sana, dan jawabannya lebih penting daripada janji di halaman promosi.
MD],
            ['cara-merilis-lagu-ke-spotify-dan-platform-lain', 'Cara Merilis Lagu ke Spotify dan Platform Lain',
                'Siapkan audio, cover, dan data lagu dengan benar agar rilisanmu lolos pemeriksaan dan tampil di platform streaming.',
                <<<'MD'
Merilis lagu bukan hanya mengunggah file. Rilisan yang rapi lebih cepat lolos pemeriksaan dan lebih mudah ditemukan pendengar.

## 1. Siapkan file audio

Gunakan hasil mastering akhir dalam format tanpa kompresi, misalnya WAV. Hindari mengubah MP3 menjadi WAV, karena kualitas yang hilang tidak akan kembali.

## 2. Buat gambar cover

Pakai gambar persegi beresolusi tinggi yang tajam. Hindari alamat situs, nomor telepon, logo platform, atau gambar milik orang lain tanpa izin. Tulisan pada cover sebaiknya sama dengan judul dan nama artis.

## 3. Lengkapi data lagu

- Judul, ditulis konsisten.
- Nama artis utama dan artis tamu.
- Pencipta lagu dan komposer.
- Genre dan bahasa.
- Keterangan bila lirik mengandung kata eksplisit.

## 4. Pilih tanggal rilis

Beri jarak antara waktu unggah dan tanggal rilis, supaya masih ada ruang jika ada yang harus diperbaiki.

## 5. Kirim untuk ditinjau

Setelah dikirim, pantau status rilisan. Jika diminta revisi, perbaiki sesuai catatan lalu kirim ulang.

## Single, EP, atau album

Untuk musisi baru, single sering menjadi langkah awal yang masuk akal: biaya produksinya lebih ringan dan perhatian pendengar terpusat pada satu lagu. EP dan album cocok ketika kamu sudah punya beberapa lagu yang saling terhubung dan ingin menceritakan sesuatu yang lebih utuh.

## Periksa audio sebelum diunggah

Dengarkan file akhir dari awal sampai selesai, jangan hanya bagian pembukanya. Cari hal berikut:

- Suara pecah atau terpotong.
- Jeda diam yang terlalu panjang di awal atau akhir.
- Versi yang salah, misalnya hasil mixing lama.
- Volume yang jauh berbeda antar lagu dalam satu album.

Putar juga di beberapa perangkat, seperti headphone, speaker kecil, dan pengeras suara mobil.

## Kesalahan yang sering membuat rilisan diminta revisi

1. Judul pada cover tidak sama dengan judul yang diisi.
2. Nama artis tamu ditulis di judul, tetapi tidak didaftarkan sebagai artis.
3. Cover buram, hasil tangkapan layar, atau memuat ajakan membeli.
4. Lagu daur ulang diunggah tanpa izin pencipta.
5. Memakai nama atau gambar yang menyerupai artis terkenal.

## Profil artis

Jika kamu sudah pernah merilis, sertakan tautan profil artismu agar lagu baru masuk ke halaman yang sama. Jika ada musisi lain dengan nama serupa, periksa hasilnya setelah tayang dan minta perbaikan bila perlu.

## Hari ketika lagu tayang

Buka lagumu di beberapa platform. Pastikan urutan lagu, judul, cover, dan nama artisnya sudah benar. Setelah itu baru sebarkan tautannya. Mengajak pendengar ke halaman yang masih keliru hanya membuang momen pertama yang berharga.

## Pertanyaan yang sering muncul

**Apakah harus punya label sendiri?**  
Tidak. Musisi independen bisa merilis atas namanya sendiri. Yang dibutuhkan adalah hak atas rekaman dan lagu yang dirilis, serta data yang lengkap.

**Bisakah mengganti audio setelah tayang?**  
Penggantian audio biasanya diperlakukan sebagai rilisan baru atau memerlukan proses khusus. Karena itu periksa file dengan teliti sebelum mengirimnya.

**Bagaimana dengan lirik?**  
Siapkan teks lirik yang sama persis dengan yang dinyanyikan. Sebagian platform menampilkan lirik lewat mitra terpisah, sehingga bisa muncul belakangan setelah lagunya tayang.

**Bolehkah merilis lagu yang sudah ada di media sosial?**  
Boleh selama haknya milikmu dan tidak terikat perjanjian lain. Pastikan juga tidak ada unggahan orang lain yang mengklaim lagu tersebut.

## Pastikan kamu berhak merilisnya

Sampel, beat, atau lagu daur ulang memerlukan izin dari pemiliknya. Simpan bukti izin atau lisensinya. Tanpa itu, lagu bisa ditolak atau diturunkan setelah tayang.
MD],
            ['menyiapkan-jadwal-rilis-lagu', 'Menyiapkan Jadwal Rilis Lagu agar Tidak Terburu-buru',
                'Susun jadwal dari rekaman, mastering, unggah, sampai promosi supaya tanggal rilis bisa ditepati.',
                <<<'MD'
Banyak rilisan terasa sepi bukan karena lagunya kurang, melainkan karena tidak ada waktu untuk mengenalkannya. Jadwal sederhana bisa membantu.

## Susun mundur dari tanggal rilis

- **Beberapa minggu sebelumnya:** rekaman, mixing, dan mastering selesai.
- **Setelah master final:** unggah ke distributor beserta cover dan data lagu.
- **Masa tunggu:** siapkan cerita di balik lagu, foto, dan potongan video pendek.
- **Hari rilis:** bagikan tautan dan ajak pendengar menyimpan lagunya.
- **Sesudah rilis:** terus buat konten; lagu tidak berhenti hidup setelah hari pertama.

## Beri ruang untuk revisi

Pemeriksaan bisa menemukan data yang tidak konsisten, cover yang tidak sesuai aturan, atau hak yang perlu dibuktikan. Kalau tanggal rilis terlalu dekat, satu koreksi kecil bisa membuat jadwal mundur.

## Siapkan juga urusan hak cipta

Sepakati siapa saja pencipta lagu dan berapa bagiannya **sebelum** lagu keluar. Membicarakannya setelah lagu mulai menghasilkan biasanya jauh lebih sulit.

## Contoh pembagian waktu

Anggap kamu punya waktu enam minggu. Angkanya bisa disesuaikan dengan kesiapanmu.

- **Minggu 1 dan 2:** selesaikan mixing dan mastering, siapkan cover.
- **Minggu 2:** unggah rilisan dan sepakati split sheet.
- **Minggu 3 dan 4:** buat foto, teks pengantar, dan video pendek.
- **Minggu 5:** mulai memberi tahu pendengar tentang tanggal rilis.
- **Minggu 6:** rilis, lalu balas komentar dan bagikan tanggapan pendengar.

## Siapkan bahan sekali, pakai berkali-kali

Satu sesi foto bisa menghasilkan gambar untuk beberapa unggahan. Rekaman proses di studio bisa dipotong menjadi video pendek. Tulis juga satu paragraf tentang isi lagu; paragraf itu bisa dipakai untuk media, pengelola playlist, dan keterangan unggahan.

## Pilih tanggal dengan sadar

Periksa apakah tanggalmu berdekatan dengan hari besar, acara yang menyita perhatian, atau rilisan artis lain yang pendengarnya sama denganmu. Tidak ada hari yang pasti terbaik. Yang penting kamu punya tenaga untuk mempromosikan lagu pada hari itu dan sesudahnya.

## Jika jadwal meleset

Lebih baik memundurkan tanggal daripada merilis dengan data yang salah. Jika sudah terlanjur mengumumkan, sampaikan tanggal barunya dengan jujur dan beri alasan singkat.

## Buat catatan untuk rilisan berikutnya

Setelah beberapa minggu, tulis apa yang berjalan baik, apa yang terlambat, dan unggahan mana yang paling banyak ditanggapi. Jadwal keduamu akan jauh lebih mudah disusun daripada yang pertama.

## Pertanyaan yang sering muncul

**Apakah enam minggu selalu cukup?**  
Tidak selalu. Album, kolaborasi, atau lagu yang memerlukan izin pemakaian sampel sebaiknya diberi waktu lebih panjang. Tentukan tanggal setelah semua izin sudah di tangan.

**Apa yang dikerjakan bila tidak punya tim?**  
Pilih sedikit kegiatan yang sanggup kamu jalankan secara konsisten. Tiga unggahan yang dikerjakan dengan baik lebih berguna daripada jadwal padat yang berhenti di tengah jalan.

**Kapan sebaiknya mengumumkan tanggal rilis?**  
Setelah rilisan diterima dan tanggalnya terkonfirmasi. Mengumumkan terlalu dini berisiko harus diralat bila ada revisi.

**Perlukah mengiklankan lagu?**  
Iklan bisa membantu, tetapi tidak wajib. Mulailah dengan anggaran yang sanggup hilang, catat hasilnya, dan jangan pernah membeli pemutaran palsu.

## Ukur hasilnya

Lihat laporan pemutaran secara berkala: platform mana yang paling banyak, dan kapan naiknya. Catatan itu berguna untuk menentukan cara promosi pada rilisan berikutnya.
MD],
            ['apa-itu-publishing-musik', 'Apa Itu Publishing Musik dan Bedanya dengan Distribusi',
                'Publishing mengurus hak cipta lagu, sedangkan distribusi mengurus rekamannya. Pahami keduanya agar royaltimu tidak terlewat.',
                <<<'MD'
Satu lagu yang kamu dengar sebenarnya membawa **dua hak** yang berbeda.

## Hak atas ciptaan dan hak atas rekaman

- **Ciptaan:** lirik dan komposisi. Pemiliknya pencipta lagu.
- **Rekaman:** hasil suara yang diproduksi. Pemiliknya biasanya pihak yang membiayai atau memproduksi rekaman.

Orangnya bisa sama, bisa juga berbeda. Saat penyanyi lain membawakan lagumu, rekamannya milik mereka, tetapi ciptaannya tetap milikmu.

## Tugas penerbit musik (publisher)

1. Mencatat dan mendaftarkan karya.
2. Mengelola izin penggunaan lagu, misalnya untuk film atau iklan.
3. Memantau penggunaan dan mengumpulkan royalti ciptaan.
4. Membagikan royalti sesuai perjanjian.

## Mengapa tidak cukup dengan distribusi

Distributor meneruskan rekaman ke platform. Pengurusan hak ciptaan punya jalurnya sendiri. Jika hanya mengurus distribusi, sebagian pendapatan yang menjadi hak pencipta bisa tidak pernah ditagih.

## Contoh sederhana

Misalnya kamu menulis lagu bersama seorang teman, lalu merekamnya sendiri. Kamu memegang hak atas rekaman, sedangkan hak atas ciptaan dibagi berdua sesuai kesepakatan. Ketika lagu itu kemudian dinyanyikan ulang oleh orang lain, hak ciptaan kalian tetap ikut, walaupun rekaman barunya bukan milik kalian.

## Hak moral dan hak ekonomi

Hak cipta pada dasarnya memuat dua hal. **Hak moral** melekat pada pencipta, antara lain hak untuk dicantumkan namanya. **Hak ekonomi** berkaitan dengan manfaat finansial dari pemakaian karya, dan inilah yang dapat dikelola bersama penerbit. Di Indonesia, hal ini diatur dalam Undang-Undang Hak Cipta.

## Siapa yang membutuhkan publishing

- Pencipta lagu, termasuk yang tidak menyanyi.
- Penyanyi yang menulis lagunya sendiri.
- Komposer musik untuk film, iklan, atau gim.
- Band yang anggotanya menulis bersama.

## Dokumen yang sebaiknya disiapkan

- Identitas setiap pencipta sesuai kartu identitas.
- Judul lagu dan lirik lengkap.
- Split sheet yang sudah ditandatangani.
- Bukti waktu penciptaan, seperti rekaman demo atau draf lirik.
- Data rekening untuk pembayaran.

## Salah paham yang umum

**Lagu sudah diunggah, berarti sudah terlindungi.** Unggahan bisa menjadi jejak, tetapi tidak menggantikan pencatatan dan pengelolaan hak.

**Publishing hanya untuk lagu terkenal.** Data yang dicatat sejak awal justru paling mudah diurus sebelum lagunya ramai.

**Penerbit mengambil alih lagu.** Tergantung isi perjanjiannya. Ada perjanjian pengelolaan, ada pula pengalihan hak. Keduanya sangat berbeda, jadi baca dengan teliti.

## Pertanyaan yang sering muncul

**Apakah penyanyi otomatis mendapat royalti ciptaan?**  
Tidak. Royalti ciptaan menjadi hak pencipta atau pemegang hak cipta. Penyanyi yang tidak ikut menulis bisa memperoleh bagian dari sisi rekaman atau pertunjukan sesuai perjanjian.

**Bolehkah satu lagu didaftarkan di dua penerbit?**  
Untuk bagian hak yang sama, sebaiknya tidak, karena bisa menimbulkan klaim ganda. Pencipta yang berbeda dapat memiliki penerbit berbeda untuk bagiannya masing-masing.

**Bagaimana dengan lagu lama yang belum pernah dicatat?**  
Kumpulkan lirik, demo, tanggal pembuatan, dan data rekan penciptanya, lalu daftarkan. Lagu lama yang masih diputar tetap layak diurus.

**Apakah publishing sama dengan mendaftarkan hak cipta ke negara?**  
Tidak sama. Pencatatan ciptaan adalah urusan administrasi dengan negara, sedangkan publishing adalah pengelolaan pemakaian dan royaltinya. Keduanya bisa saling melengkapi.

## Sebelum menandatangani perjanjian

Perhatikan karya mana saja yang diserahkan, berapa persen bagian penerbit, berapa lama perjanjian berlaku, dan bagaimana cara mengakhirinya. Jika ada bagian yang tidak jelas, tanyakan sebelum setuju.
MD],
            ['split-sheet-lagu-untuk-pencipta', 'Split Sheet: Cara Membagi Hak Cipta Lagu Sejak Awal',
                'Split sheet mencatat siapa saja pencipta lagu dan berapa bagiannya, sehingga pembagian royalti tidak menjadi sengketa.',
                <<<'MD'
Lagu yang ditulis bersama perlu kesepakatan tertulis. Dokumen itu disebut **split sheet**.

## Isi split sheet

- Judul lagu, termasuk judul alternatif.
- Nama lengkap setiap pencipta sesuai identitas.
- Peran masing-masing: lirik, melodi, atau aransemen yang disepakati ikut dihitung.
- Persentase bagian tiap orang, dengan total 100%.
- Tanggal dan tanda tangan semua pihak.

## Kapan membuatnya

Sedini mungkin, saat ingatan tentang siapa membuat apa masih segar. Menunda sampai lagu populer sering berujung perbedaan pendapat.

## Cara membagi

Tidak ada satu rumus wajib. Sebagian kelompok membagi rata, sebagian menimbang kontribusi. Yang penting semua pihak sepakat dan menuliskannya.

## Contoh pembagian

Sebuah lagu ditulis tiga orang. Dewi menulis seluruh lirik, Raka membuat melodi, dan Bima menyumbang bagian jembatan lagu. Mereka bisa sepakat, misalnya, 45% untuk Dewi, 40% untuk Raka, dan 15% untuk Bima. Angka ini hanya contoh. Kelompok lain dengan cerita yang sama bisa memilih membagi rata.

## Cara membicarakannya tanpa canggung

- Sampaikan di awal sesi bahwa pembagian akan dicatat di akhir.
- Bicarakan kontribusi, bukan siapa yang paling penting.
- Bila belum sepakat, tuliskan dulu pendapat masing-masing dan tetapkan tanggal untuk memutuskan.
- Libatkan pihak penengah yang dipercaya jika diperlukan.

## Siapa yang biasanya tidak otomatis dihitung pencipta

Pemain musik sesi, teknisi rekaman, atau orang yang hanya memberi saran singkat umumnya tidak otomatis menjadi pencipta. Peran mereka bisa dihargai lewat bayaran atau perjanjian lain. Jika ada keraguan, sepakati secara tertulis sebelum rilis.

## Simpan dan bagikan salinannya

Setiap pihak sebaiknya memegang salinan yang sama, dalam bentuk cetak maupun digital. Beri nama file yang jelas, misalnya judul lagu dan tanggal tanda tangan.

## Mengubah split sheet

Perubahan bisa terjadi, misalnya lirik ditulis ulang oleh pencipta tambahan. Buat dokumen baru, cantumkan bahwa dokumen itu menggantikan yang lama, dan minta tanda tangan semua pihak. Jangan mencoret angka pada dokumen lama.

## Jika lagu memakai karya orang lain

Sampel atau kutipan lirik dari lagu lain memerlukan izin pemiliknya. Split sheet antar pencipta tidak menggantikan izin tersebut.

## Pertanyaan yang sering muncul

**Apakah split sheet harus memakai materai?**  
Kekuatan dan bentuk perjanjian bisa bergantung pada kebutuhan pembuktiannya. Untuk karya bernilai besar atau banyak pihak, mintalah pendapat konsultan hukum.

**Bagaimana jika salah satu pencipta tidak bisa dihubungi?**  
Kumpulkan bukti kontribusi, seperti percakapan, demo, dan draf lirik, serta catat usaha menghubunginya. Jangan menghapus namanya atau mengambil bagiannya.

**Apakah beatmaker termasuk pencipta?**  
Bisa, bila ia menyumbang komposisi dan disepakati demikian. Jika beat dibeli lewat lisensi, baca isi lisensinya karena di sana biasanya diatur pembagian haknya.

**Kapan bagian boleh diubah?**  
Hanya dengan persetujuan semua pihak yang tercantum, lalu dituangkan dalam dokumen baru.

## Kesalahan yang sering terjadi

1. Hanya sepakat secara lisan atau lewat percakapan singkat.
2. Memakai nama panggung tanpa nama asli.
3. Lupa memperbarui dokumen ketika ada pencipta tambahan.
4. Tidak menyimpan salinan untuk semua pihak.

Split sheet juga mempermudah pendaftaran karya, karena data pencipta dan bagiannya sudah jelas sejak awal.
MD],
            ['dari-mana-royalti-musik-berasal', 'Dari Mana Royalti Musik Berasal',
                'Streaming hanya salah satu sumber. Kenali royalti rekaman dan royalti ciptaan agar tidak ada pendapatan yang terlewat.',
                <<<'MD'
Royalti adalah imbalan atas pemakaian karya. Sumbernya lebih dari satu, dan tiap sumber punya jalur pengumpulan sendiri.

## Royalti dari rekaman

Muncul ketika rekaman diputar atau diunduh di layanan digital. Umumnya dikumpulkan lewat distributor atau aggregator.

## Royalti dari ciptaan

Muncul ketika lagunya digunakan, siapa pun yang merekamnya, misalnya:

- Pemutaran di platform streaming.
- Penggandaan fisik seperti CD.
- Pemakaian dalam film, iklan, atau video melalui izin sinkronisasi.
- Pemutaran dan pertunjukan di ruang publik, yang dikelola lembaga manajemen kolektif.

## Mengapa nilainya berbeda-beda

Tidak ada tarif tunggal per pemutaran. Nilai bisa berbeda menurut platform, negara pendengar, jenis langganan, dan perjanjian yang berlaku. Karena itu, waspadai janji pendapatan pasti per sekian pemutaran.

## Satu pemutaran, beberapa hak

Ketika sebuah lagu diputar di layanan streaming, ada rekaman yang dipakai dan ada ciptaan yang dipakai. Keduanya bisa menghasilkan pembayaran terpisah, kepada pihak yang berbeda, melalui jalur yang berbeda. Inilah alasan musisi yang juga menulis lagunya perlu mengurus dua sisi.

## Membaca laporan royalti

Perhatikan bagian berikut:

- **Periode pemakaian**, yang sering berbeda dari tanggal pembayaran.
- **Platform dan negara**, untuk melihat di mana pendengarmu berada.
- **Judul lagu**, pastikan semua lagumu tercatat.
- **Potongan**, cocokkan dengan perjanjian yang kamu tanda tangani.

Jika sebuah lagu yang jelas diputar tidak muncul, periksa dulu periodenya, lalu tanyakan kepada pengelolanya dengan menyertakan judul dan kode lagu.

## Penyebab royalti tidak sampai

1. Nama pencipta ditulis berbeda di tiap pendaftaran.
2. Lagu belum didaftarkan untuk pengelolaan hak cipta.
3. Persentase antar pencipta belum disepakati.
4. Data rekening tidak lengkap atau sudah tidak aktif.
5. Ada klaim ganda atas karya yang sama.

## Mengelola harapan

Pada tahap awal, royalti biasanya kecil. Perlakukan sebagai salah satu sumber, di samping panggung, penjualan merchandise, dan kerja sama. Katalog yang terus bertambah dan tercatat rapi lebih berharga daripada mengejar satu lagu yang viral.

## Pajak dan pencatatan

Simpan bukti pembayaran dan laporan. Royalti adalah penghasilan, sehingga catatan yang rapi akan memudahkan saat mengurus pajak. Untuk kasus yang rumit, tanyakan kepada konsultan pajak.

## Pertanyaan yang sering muncul

**Mengapa jumlah pemutaran tinggi tetapi royalti kecil?**  
Nilai per pemutaran berbeda menurut negara dan jenis langganan pendengar. Potongan dan pembagian dengan pencipta lain juga mengurangi bagian yang kamu terima.

**Apakah lagu yang diputar di kafe menghasilkan royalti?**  
Pemakaian lagu di tempat usaha termasuk penggunaan komersial yang royaltinya dikelola melalui lembaga manajemen kolektif. Pencipta perlu terdaftar agar bagiannya bisa disalurkan.

**Bagaimana dengan video yang memakai lagu saya?**  
Tergantung platform dan izin yang berlaku. Laporkan pemakaian tanpa izin kepada pengelola hakmu, dengan menyertakan tautan dan bukti kepemilikan.

**Seberapa sering harus memeriksa laporan?**  
Setiap kali laporan baru terbit. Kesalahan data lebih mudah diperbaiki selagi periodenya masih baru.

## Agar royalti tidak terlewat

1. Isi data lagu dan pencipta dengan lengkap dan konsisten.
2. Buat split sheet untuk lagu yang ditulis bersama.
3. Urus distribusi **dan** publishing.
4. Simpan data pembayaran yang benar.
5. Baca laporan secara berkala dan tanyakan jika ada yang tidak sesuai.

Pembayaran biasanya tertunda beberapa waktu setelah pemakaian, karena laporan dari platform perlu dikumpulkan dan dihitung dahulu.
MD],
        ];

        foreach ($articles as $i => [$slug, $title, $excerpt, $body]) {
            Article::firstOrCreate(['slug' => $slug], compact('title', 'excerpt', 'body') + ['published_at' => now()->subMinutes($i)]);
        }
    }
}
