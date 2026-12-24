@include('errors.page', [
    'code' => '500',
    'title' => 'Terjadi kesalahan di server',
    'lead' => 'Bukan salah Anda. Permintaan tidak bisa diselesaikan dan kesalahannya sudah tercatat.',
    'steps' => [
        ['Muat ulang sekali.', 'Gangguan sesaat sering hilang dengan sendirinya.'],
        ['Sedang mengunggah rilis?', 'Cek daftar Draft dulu sebelum mengulang, supaya rilis tidak ganda.'],
        ['Masih muncul?', 'Hubungi admin dan sebutkan halaman serta waktu kejadian.'],
    ],
    'actions' => ['reload', 'home'],
])
