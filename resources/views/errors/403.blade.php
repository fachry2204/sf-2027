@include('errors.page', [
    'code' => '403',
    'title' => 'Akses ditolak',
    'lead' => 'Akun Anda sudah masuk, tapi tidak punya izin untuk membuka halaman ini.',
    'steps' => [
        ['Pastikan akunnya benar.', 'Akun admin dan akun pengguna terpisah, halaman admin tidak bisa dibuka dari akun pengguna.'],
        ['Minta izin.', 'Admin bisa menambahkan izin lewat menu Manajemen Pengguna, bagian peran.'],
        ['Sebutkan kode referensi', 'di samping saat meminta, supaya admin tahu halaman mana yang dimaksud.'],
    ],
    'actions' => ['home', 'login'],
])
