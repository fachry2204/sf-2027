@include('errors.page', [
    'code' => '500',
    'title' => 'Terjadi kesalahan di server',
    'lead' => 'Bukan salah Anda. Permintaan tidak bisa diselesaikan dan kesalahannya sudah tercatat.',
    'steps' => [
        ['Muat ulang sekali.', 'Gangguan sesaat sering hilang dengan sendirinya.'],
        ['Sedang mengunggah rilis?', 'Cek daftar Draft dulu sebelum mengulang, supaya rilis tidak ganda.'],
        ['Masih muncul?', 'Kirim kode referensi dan waktu kejadian ke admin.'],
    ],
    'actions' => ['reload', 'home'],
    'hint' => ' Kode yang sama tercatat di log server bersama kesalahannya.',
])
