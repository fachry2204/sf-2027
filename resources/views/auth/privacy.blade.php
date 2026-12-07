@extends('layouts.guest')
@section('title')
Kebijakan Privasi
@endsection
@section('content')
<div class="mx-3 mx-lg-0">
    <main class="card my-5 col-xl-9 col-xxl-8 mx-auto rounded-4 overflow-hidden border-3 p-4">
        <div class="card-body">
            <a href="{{ url('/') }}" class="d-block text-center mb-4">
                <img src="{{ app_logo('build/images/logo-soundfresh-full-white.webp') }}" width="145" alt="{{ app_name() }}">
            </a>

            <h1 class="text-center mb-4">Kebijakan Privasi {{ app_name() }}</h1>
            <p>Kebijakan ini menjelaskan data pribadi apa yang kami kumpulkan saat Anda menggunakan {{ app_name() }}, untuk apa data itu dipakai, dan hak Anda atasnya. Kebijakan ini mengacu pada Undang-Undang Nomor 27 Tahun 2022 tentang Perlindungan Data Pribadi.</p>

            <h2 class="h4 mt-4">1. Pengendali data</h2>
            <p>{{ company_name() }}, {{ app(\App\Services\SystemSettings::class)->get('company_address') }}. Hubungi kami di {{ app(\App\Services\SystemSettings::class)->get('company_email') }} atau {{ app(\App\Services\SystemSettings::class)->get('company_phone') }}.</p>

            <h2 class="h4 mt-4">2. Data yang kami kumpulkan</h2>
            <ul>
                <li><strong>Data akun dan profil:</strong> nama, email, nomor telepon, alamat, dan data perusahaan jika Anda mendaftar sebagai perusahaan.</li>
                <li><strong>Data identitas dan pajak:</strong> nomor KTP, NPWP pribadi atau perusahaan, dan NIB perusahaan bila diperlukan untuk kontrak dan pelaporan.</li>
                <li><strong>Data rekening bank:</strong> nama bank, cabang, nama pemilik rekening, dan nomor rekening untuk pembayaran royalti.</li>
                <li><strong>Data karya:</strong> informasi rilis, file audio, artwork, dan dokumen kontrak yang Anda unggah.</li>
                <li><strong>Data penggunaan dan teknis:</strong> alamat IP dan jenis peramban (user agent) yang tercatat saat Anda masuk atau menggunakan aplikasi.</li>
            </ul>

            <h2 class="h4 mt-4">3. Tujuan penggunaan</h2>
            <ul>
                <li>Membuat dan mengelola akun, serta memverifikasi identitas Anda.</li>
                <li>Mendistribusikan karya Anda dan menghitung serta membayar royalti.</li>
                <li>Membuat kontrak dan dokumen yang berkaitan dengan layanan.</li>
                <li>Mengirim notifikasi tentang status rilis, kontrak, dan pembayaran melalui email dan WhatsApp.</li>
                <li>Mencatat aktivitas untuk keamanan dan kewajiban administrasi.</li>
            </ul>

            <h2 class="h4 mt-4">4. Penyimpanan dan pihak ketiga</h2>
            <p>File rilis dapat disimpan di server kami dan di Google Drive yang diakses melalui rclone. Kami juga menggunakan layanan pengiriman email dan layanan pesan WhatsApp untuk notifikasi. Layanan ini hanya menerima data yang diperlukan untuk mengirim pesan atau menyimpan file.</p>
            <p>Penggunaan informasi yang kami terima dari Google API mematuhi Kebijakan Data Pengguna Layanan API Google, termasuk persyaratan Penggunaan Terbatas.</p>

            <h2 class="h4 mt-4">5. Cookie</h2>
            <p>Aplikasi menggunakan cookie sesi agar Anda tetap masuk. Kami tidak memasang skrip analitik pihak ketiga pada halaman aplikasi.</p>

            <h2 class="h4 mt-4">6. Lama penyimpanan</h2>
            <p>Data disimpan selama akun Anda aktif dan selama masih diperlukan untuk kewajiban hukum, perpajakan, dan pelaporan royalti.</p>

            <h2 class="h4 mt-4">7. Hak Anda</h2>
            <p>Anda dapat meminta akses, perbaikan, penghapusan, atau pembatasan penggunaan data pribadi Anda, serta menarik persetujuan yang pernah Anda berikan. Ajukan permintaan melalui {{ app(\App\Services\SystemSettings::class)->get('company_email') }}. Permintaan penghapusan dapat tidak dipenuhi jika data masih diperlukan untuk kewajiban hukum atau perpajakan.</p>

            <h2 class="h4 mt-4">8. Perubahan kebijakan</h2>
            <p>Kami dapat memperbarui kebijakan ini. Versi terbaru selalu tersedia di halaman ini.</p>

            <p class="mt-4"><a href="{{ url('/') }}">Kembali ke beranda</a></p>
        </div>
    </main>
</div>
@endsection
