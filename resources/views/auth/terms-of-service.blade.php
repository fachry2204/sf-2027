@extends('layouts.guest')
@section('title')
Ketentuan Layanan
@endsection
@section('content')
<div class="mx-3 mx-lg-0">
    <main class="card my-5 col-xl-9 col-xxl-8 mx-auto rounded-4 overflow-hidden border-3 p-4">
        <div class="card-body">
            <a href="{{ url('/') }}" class="d-block text-center mb-4">
                <img src="{{ app_logo('build/images/logo-soundfresh-full-white.webp') }}" width="145" alt="{{ app_name() }}">
            </a>

            <h1 class="text-center mb-4">Ketentuan Layanan {{ app_name() }}</h1>
            <p>Ketentuan ini mengatur penggunaan layanan {{ app_name() }} yang dikelola oleh {{ company_name() }}. Dengan membuat akun atau menggunakan layanan, Anda menyetujui ketentuan ini. Jika Anda tidak setuju, jangan gunakan layanan.</p>

            <h2 class="h4 mt-4">1. Akun</h2>
            <ul>
                <li>Anda wajib memberikan data yang benar dan menjaga kerahasiaan kata sandi.</li>
                <li>Anda bertanggung jawab atas seluruh aktivitas yang terjadi melalui akun Anda.</li>
                <li>Anda wajib memberi tahu kami jika mengetahui akun Anda digunakan tanpa izin.</li>
            </ul>

            <h2 class="h4 mt-4">2. Layanan</h2>
            <p>{{ app_name() }} menyediakan layanan distribusi musik, pengelolaan rilis, dan pelaporan royalti. Kami dapat mengubah, menambah, atau menghentikan fitur tertentu. Kami akan memberi tahu Anda jika perubahan tersebut memengaruhi penggunaan Anda.</p>

            <h2 class="h4 mt-4">3. Karya dan hak</h2>
            <ul>
                <li>Anda menyatakan memiliki hak atau izin untuk setiap karya yang Anda unggah, termasuk audio, artwork, dan metadata.</li>
                <li>Hak cipta atas karya tetap milik Anda atau pemegang haknya. Anda memberi kami izin terbatas untuk menyimpan, memproses, dan menyalurkan karya ke platform yang Anda pilih, sejauh diperlukan untuk memberikan layanan.</li>
                <li>Kami dapat menolak atau menghapus karya yang melanggar hak pihak lain atau hukum yang berlaku.</li>
            </ul>

            <h2 class="h4 mt-4">4. Royalti dan pembayaran</h2>
            <p>Royalti dihitung dari laporan yang diterima dari platform mitra dan dibayarkan sesuai jadwal dan ketentuan yang berlaku pada akun Anda. Anda bertanggung jawab atas kebenaran data rekening dan data pajak yang Anda berikan.</p>

            <h2 class="h4 mt-4">5. Larangan</h2>
            <ul>
                <li>Mengunggah konten yang melanggar hukum, hak cipta pihak lain, atau kebijakan platform distribusi.</li>
                <li>Mencoba mengakses sistem, data, atau akun milik pengguna lain.</li>
                <li>Mengganggu, merusak, atau menyalahgunakan layanan.</li>
            </ul>

            <h2 class="h4 mt-4">6. Penghentian</h2>
            <p>Anda dapat berhenti menggunakan layanan kapan saja. Kami dapat menangguhkan atau menutup akun yang melanggar ketentuan ini. Kewajiban pembayaran royalti yang sudah menjadi hak Anda dan kewajiban hukum kami tetap berlaku setelah akun ditutup.</p>

            <h2 class="h4 mt-4">7. Batasan tanggung jawab</h2>
            <p>Layanan disediakan sebagaimana adanya sejauh diizinkan hukum yang berlaku. Kami tidak bertanggung jawab atas kerugian tidak langsung, termasuk kehilangan pendapatan yang timbul dari gangguan pihak ketiga, platform mitra, atau kesalahan data yang Anda berikan.</p>

            <h2 class="h4 mt-4">8. Hukum yang berlaku</h2>
            <p>Ketentuan ini tunduk pada hukum Republik Indonesia. Sengketa diselesaikan terlebih dahulu melalui musyawarah.</p>

            <h2 class="h4 mt-4">9. Perubahan ketentuan</h2>
            <p>Kami dapat memperbarui ketentuan ini. Versi terbaru selalu tersedia di halaman ini. Penggunaan layanan setelah perubahan berarti Anda menyetujui ketentuan yang baru.</p>

            <h2 class="h4 mt-4">10. Kontak</h2>
            <p>Pertanyaan tentang ketentuan ini dapat dikirim ke {{ app(\App\Services\SystemSettings::class)->get('company_email') }}.</p>

            <p class="mt-4"><a href="{{ url('/') }}">Kembali ke beranda</a></p>
        </div>
    </main>
</div>
@endsection
