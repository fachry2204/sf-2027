@include('errors.page', [
    'code' => '429',
    'title' => 'Terlalu banyak permintaan',
    'lead' => 'Anda mengirim permintaan terlalu cepat dalam waktu singkat, jadi dijeda sebentar.',
    'steps' => [
        ['Tunggu hitungan mundur selesai.', 'Tombol Coba lagi aktif sendiri setelah itu.'],
        ['Jangan tekan tombol berulang.', 'Setiap tekanan dihitung sebagai permintaan baru.'],
        ['Tetap terblokir?', 'Hubungi admin dan sebutkan waktu kejadian.'],
    ],
    'actions' => ['retry', 'back'],
])
