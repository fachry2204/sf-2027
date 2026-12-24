@include('errors.page', [
    'code' => '404',
    'title' => 'Halaman tidak ditemukan',
    'lead' => 'Alamat yang Anda buka tidak ada, atau halamannya sudah dipindahkan.',
    'steps' => [
        ['Cek alamatnya.', 'Salah satu huruf saja sudah cukup membuat alamat tidak dikenali.'],
        ['Buka lewat menu.', 'Kembali ke halaman sebelumnya, lalu pilih halaman yang Anda cari dari menu.'],
        ['Tautan dari email atau pesan?', 'Minta pengirim mengirim ulang, tautan lama bisa sudah tidak berlaku.'],
    ],
    'actions' => ['home', 'back'],
])
