@php
    $minutes = (int) config('session.lifetime');
    $duration = $minutes >= 60 && $minutes % 60 === 0 ? ($minutes / 60).' jam' : $minutes.' menit';
@endphp
@include('errors.page', [
    'code' => '419',
    'title' => 'Sesi berakhir',
    'lead' => 'Anda terlalu lama tidak aktif, jadi sesi ditutup demi keamanan. Isian yang baru saja dikirim tidak diproses.',
    'steps' => [
        ['Masuk lagi.', 'Sesi tetap aktif sampai '.$duration.' tanpa aktivitas.'],
        ['Ulangi isian tadi.', 'Data dari formulir yang belum terkirim tidak tersimpan.'],
        ['Sering terjadi?', 'Pastikan browser tidak menghapus cookie saat ditutup.'],
    ],
    'actions' => ['login', 'back'],
])
