<?php

namespace App\Services;

use App\Models\Release;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Everything editable on the landing page, kept in app_settings (keys "landing.*").
 * An empty value means "use the default", so default texts keep following the visitor's language.
 */
class LandingSettings
{
    /** section => [title, [name => [label, type, default]]]; type: text|textarea|lines|toggle|number */
    public function sections(): array
    {
        return [
            'featured' => [__('Rilis unggulan'), [
                'show_cards' => [__('Tampilkan kartu melayang'), 'toggle', true],
                'sleeve_title' => [__('Judul sampul contoh'), 'text', __('Lagu pertamamu')],
                'royalty_label' => [__('Kartu contoh royalti: label'), 'text', __('Contoh royalti bulan ini')],
                'royalty_amount' => [__('Kartu contoh royalti: angka'), 'text', 'Rp 2.450.000'],
                'streaming_label' => [__('Kartu contoh streaming'), 'text', __('Contoh performa streaming')],
                'example_status_label' => [__('Kartu contoh status'), 'text', __('Contoh status rilis')],
                'featured_label' => [__('Label saat ada rilis unggulan'), 'text', __('Rilis unggulan')],
            ]],
            'header' => [__('Header dan SEO'), [
                'seo_title' => [__('Judul tab browser'), 'text', __('Aggregator Musik Gratis Indonesia & Publishing').' | SoundFresh'],
                'seo_description' => [__('Deskripsi untuk mesin pencari'), 'textarea', __('SoundFresh, aggregator musik gratis Indonesia. Rilis lagu ke Spotify, Apple Music, YouTube Music, dan TikTok, plus publishing musik dan laporan royalti.')],
                'nav_home' => [__('Menu 1'), 'text', __('Beranda')],
                'nav_services' => [__('Menu 2'), 'text', __('Layanan')],
                'nav_releases' => [__('Menu 3'), 'text', __('Rilis')],
                'nav_contact' => [__('Menu 4'), 'text', __('Kontak')],
                'btn_login' => [__('Tombol masuk'), 'text', __('Masuk')],
                'btn_register' => [__('Tombol daftar'), 'text', __('Daftar Gratis')],
            ]],
            'hero' => [__('Bagian utama'), [
                'hero_video' => [__('Video latar YouTube (isi "tidak" untuk mematikan)'), 'text', 'https://www.youtube.com/watch?v=CZ6wd4lp-S4'],
                'hero_chip' => [__('Label kecil'), 'text', __('Aggregator musik Indonesia dan publishing')],
                'hero_title1' => [__('Judul baris 1'), 'text', __('Bawa lagumu')],
                'hero_title2' => [__('Judul baris 2 (berwarna)'), 'text', __('ke telinga')],
                'hero_title3' => [__('Judul baris 3 (bergaris)'), 'text', __('dunia')],
                'hero_lead' => [__('Kalimat penjelas'), 'textarea', __('Aggregator musik gratis untuk merilis lagu ke Spotify, Apple Music, dan YouTube Music, mengurus publishing, serta memantau royalti dari satu akun.')],
                'hero_primary' => [__('Tombol utama'), 'text', __('Mulai Rilis')],
                'hero_secondary' => [__('Tombol kedua'), 'text', __('Lihat Layanan')],
                'hero_people' => [__('Kalimat di bawah tombol'), 'text', __('Untuk musisi, label, dan kreator Indonesia')],
            ]],
            'platforms' => [__('Pita platform'), [
                'platforms' => [__('Platform (satu per baris)'), 'lines', "Spotify\nApple Music\nYouTube Music\nTikTok\nDeezer"],
                'tape_words' => [__('Kata di pita belakang (satu per baris)'), 'lines', "Single\nAlbum\nPublishing\nSplit sheet\n".__('Royalti')."\n".__('Analitik')],
            ]],
            'stats' => [__('Angka kepercayaan'), [
                'show_stats' => [__('Tampilkan kartu angka'), 'toggle', true],
                'stats_title' => [__('Judul'), 'text', __('Sudah dipercaya musisi Indonesia')],
                'stats_lead' => [__('Penjelasan'), 'textarea', __('Angka dihitung otomatis dari rilis yang sudah tayang lewat SoundFresh.')],
                'stat_artists' => [__('Kartu artis: penjelasan'), 'text', __('Musisi dan grup yang karyanya sudah tayang.')],
                'stat_tracks' => [__('Kartu track: penjelasan'), 'text', __('Lagu yang sudah didistribusikan ke platform digital.')],
                'stat_albums' => [__('Kartu album: penjelasan'), 'text', __('Album yang sudah dirilis bersama SoundFresh.')],
            ]],
            'services' => [__('Layanan'), [
                'services_title' => [__('Judul'), 'text', __('Aggregator musik dan publishing untuk lagumu')],
                'services_lead' => [__('Penjelasan'), 'textarea', __('Dari unggah master sampai laporan royalti, semuanya tercatat di tempat yang sama.')],
                'service1_title' => [__('Kartu 1: judul'), 'text', __('Distribusi Digital')],
                'service1_text' => [__('Kartu 1: isi'), 'textarea', __('Kirim single atau album ke Spotify, Apple Music, YouTube Music, TikTok, dan platform streaming global lainnya. Unggah audio dan cover sekali saja, lalu pantau status rilismu dari tinjauan sampai tayang.')],
                'service2_title' => [__('Kartu 2: judul'), 'text', __('Publishing Musik')],
                'service2_text' => [__('Kartu 2: isi'), 'textarea', __('Daftarkan karya ciptamu, atur pembagian hak lewat split sheet, dan simpan perjanjian serta dokumen hak cipta dengan rapi. Semua pencipta bisa melihat bagiannya dengan jelas.')],
                'service3_title' => [__('Kartu 3: judul'), 'text', __('Analitik dan Royalti')],
                'service3_text' => [__('Kartu 3: isi'), 'textarea', __('Lihat performa streaming per lagu, per platform, dan per negara, lengkap dengan laporan royalti yang mudah dibaca. Pantau pendapatanmu dan tarik saldo kapan pun siap.')],
            ]],
            'releases' => [__('Rilis terbaru'), [
                'show_releases' => [__('Tampilkan bagian rilis'), 'toggle', true],
                'releases_title' => [__('Judul'), 'text', __('Baru rilis dari artis SoundFresh')],
                'releases_more' => [__('Tombol lihat semua'), 'text', __('Lihat semua rilis')],
                'releases_count' => [__('Jumlah rilis (3 sampai 12)'), 'number', '6'],
            ]],
            'cta' => [__('Ajakan daftar'), [
                'show_cta' => [__('Tampilkan ajakan daftar'), 'toggle', true],
                'cta_title' => [__('Judul'), 'text', __('Saatnya lagumu didengar')],
                'cta_text' => [__('Penjelasan'), 'textarea', __('Buat akun, unggah karya pertamamu, dan kami bantu sampai terbit.')],
                'cta_button' => [__('Tombol'), 'text', __('Daftar Sekarang')],
            ]],
            'faq' => [__('Tanya jawab'), [
                'show_faq' => [__('Tampilkan tanya jawab'), 'toggle', true],
                'faq_title' => [__('Judul'), 'text', __('Pertanyaan seputar aggregator dan publishing musik')],
                'faq_agg_title' => [__('Judul kolom aggregator'), 'text', __('Aggregator musik')],
                'faq_q1' => [__('Pertanyaan 1'), 'text', __('Apa itu aggregator musik?')],
                'faq_a1' => [__('Jawaban 1'), 'textarea', __('Aggregator musik adalah perantara yang mengirim lagumu ke platform streaming seperti Spotify, Apple Music, dan YouTube Music, lalu melaporkan pemutaran dan royaltinya.')],
                'faq_q2' => [__('Pertanyaan 2'), 'text', __('Apakah SoundFresh aggregator musik gratis?')],
                'faq_a2' => [__('Jawaban 2'), 'textarea', __('Membuat akun SoundFresh gratis. Ketentuan layanan dan pembagian royalti dapat dibaca di halaman Term & Condition.')],
                'faq_q3' => [__('Pertanyaan 3'), 'text', __('Lagu saya dikirim ke platform apa saja?')],
                'faq_a3' => [__('Jawaban 3'), 'textarea', __('Antara lain Spotify, Apple Music, YouTube Music, TikTok, dan Deezer.')],
                'faq_q4' => [__('Pertanyaan 4'), 'text', __('Apa yang perlu disiapkan untuk merilis lagu?')],
                'faq_a4' => [__('Jawaban 4'), 'textarea', __('File audio, gambar cover, data lagu seperti judul, artis, dan genre, serta tanggal rilis yang diinginkan.')],
                'faq_q5' => [__('Pertanyaan 5'), 'text', __('Bagaimana cara merilis lagu di SoundFresh?')],
                'faq_a5' => [__('Jawaban 5'), 'textarea', __('Daftar akun, lengkapi profil, unggah audio dan cover, lalu kirim untuk ditinjau. Status rilis bisa dipantau dari akunmu.')],
                'faq_pub_title' => [__('Judul kolom publishing'), 'text', __('Publishing musik')],
                'faq_p1' => [__('Publishing: pertanyaan 1'), 'text', __('Apa itu publishing musik?')],
                'faq_pa1' => [__('Publishing: jawaban 1'), 'textarea', __('Publishing musik mengelola hak cipta lagu: pendaftaran karya, pengumpulan royalti atas penggunaannya, dan pembagian hak di antara para pencipta.')],
                'faq_p2' => [__('Publishing: pertanyaan 2'), 'text', __('Apa bedanya aggregator dan publishing?')],
                'faq_pa2' => [__('Publishing: jawaban 2'), 'textarea', __('Aggregator mendistribusikan rekaman lagu ke platform streaming. Publishing mengurus hak atas ciptaan lagu, yaitu lirik dan komposisinya. Keduanya tersedia di SoundFresh.')],
                'faq_p3' => [__('Publishing: pertanyaan 3'), 'text', __('Royalti publishing berasal dari mana?')],
                'faq_pa3' => [__('Publishing: jawaban 3'), 'textarea', __('Antara lain dari platform streaming, penggandaan fisik seperti CD, serta lisensi untuk film, iklan, dan video.')],
                'faq_p4' => [__('Publishing: pertanyaan 4'), 'text', __('Kapan royalti publishing dibayarkan?')],
                'faq_pa4' => [__('Publishing: jawaban 4'), 'textarea', __('Secara berkala sesuai Perjanjian Pengelolaan Hak Cipta, misalnya setiap kuartal, melalui transfer bank atau metode lain yang disepakati.')],
                'faq_p5' => [__('Publishing: pertanyaan 5'), 'text', __('Apa itu split sheet?')],
                'faq_pa5' => [__('Publishing: jawaban 5'), 'textarea', __('Split sheet adalah dokumen yang mencatat siapa saja pencipta sebuah lagu dan berapa persen bagian masing-masing.')],
            ]],
            'contact' => [__('Kontak'), [
                'show_contact' => [__('Tampilkan bagian kontak'), 'toggle', true],
                'contact_title' => [__('Judul'), 'text', __('Masih ada pertanyaan?')],
                'email' => [__('Email'), 'text', (string) config('landing.email')],
                'whatsapp' => [__('Nomor HP / WhatsApp'), 'text', (string) config('landing.whatsapp')],
                'address' => [__('Alamat'), 'textarea', (string) config('landing.address')],
            ]],
            'footer' => [__('Footer'), [
                'footer_privacy' => [__('Tautan privasi'), 'text', __('Privacy')],
                'footer_terms' => [__('Tautan syarat'), 'text', __('Term & Condition')],
                'footer_contact' => [__('Tautan kontak'), 'text', __('Contact Us')],
            ]],
        ];
    }

    /** name => [label, type, default] across all sections. */
    public function fields(): array
    {
        return array_merge(...array_values(array_map(fn ($s) => $s[1], $this->sections())));
    }

    public function stored(): array
    {
        try {
            return Setting::query()->where('key', 'like', 'landing.%')->pluck('value', 'key')->all();
        } catch (QueryException $e) {
            return []; // app_settings not migrated yet: the public page must still load
        }
    }

    /** Effective values: the saved one, else the default. Toggles become booleans. */
    public function content(array $stored): array
    {
        $out = [];
        foreach ($this->fields() as $name => [, $type, $default]) {
            $value = $stored["landing.{$name}"] ?? null;
            $out[$name] = match (true) {
                $type === 'toggle' => $value === null ? $default : $value === '1',
                $value === null || $value === '' => $default,
                // Edited texts are translated too when en.json has them; otherwise they stay as typed.
                in_array($type, ['text', 'textarea'], true) => __($value),
                default => $value,
            };
        }

        return $out;
    }

    /** Saves the submitted fields only; a value equal to the default is stored as empty. */
    public function save(array $input): void
    {
        foreach ($this->fields() as $name => [, $type, $default]) {
            if (! array_key_exists($name, $input)) {
                continue;
            }
            $value = trim(str_replace("\r\n", "\n", (string) $input[$name]));
            if ($type === 'toggle') {
                $value = $value === '1' ? '1' : '0';
            } elseif ($value === '' || $value === (string) $default) {
                $value = null;
            }
            Setting::write("landing.{$name}", $value);
        }
    }

    public static function lines(string $value): array
    {
        return array_slice(array_values(array_filter(array_map('trim', explode("\n", $value)))), 0, 10);
    }

    /** Logo already shipped with the app for a platform name, or null (then only the name shows). */
    public static function logo(string $platform): ?string
    {
        $key = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($platform)), '_');
        $file = [
            'apple_music' => 'apple_music.png',
            'youtube_music' => 'youtube_music_round.webp',
            'amazon_music' => 'amazon_music_cyan.webp',
        ][$key] ?? "{$key}.webp";

        return $key !== '' && is_file(public_path("images/platforms/{$file}")) ? "images/platforms/{$file}" : null;
    }

    /**
     * What the public may see: published AND its release date has arrived.
     * Older releases only carry the planned date (releaseon), hence the fallback.
     */
    public static function publicReleases(): Builder
    {
        return Release::where('status', 'released')
            ->whereRaw('COALESCE(releaseddate, releaseon) <= ?', [today()->toDateString()]);
    }

    public static function newestFirst(Builder $query): Builder
    {
        return $query->orderByRaw('COALESCE(releaseddate, releaseon) DESC')->orderByDesc('id');
    }

    /** The chosen release, or null when none is chosen or it is no longer published. */
    public function featured(array $stored): ?Release
    {
        $id = (int) ($stored['landing.featured'] ?? 0);

        return $id ? self::publicReleases()->with('cover')->find($id) : null;
    }

    /** Data for the public Terms ("terms") and Privacy ("privacy") pages. */
    public function legalPage(string $doc): array
    {
        [$heading, $title, $description, $route] = $doc === 'privacy'
            ? [__('Kebijakan Privasi'), __('Kebijakan Privasi').' | SoundFresh', __('Cara SoundFresh mengumpulkan, memakai, menyimpan, dan melindungi data pribadi pengguna.'), 'landing.privacy']
            : ['SYARAT DAN KETENTUAN PENGGUNAAN LAYANAN PENERBIT MUSIK (MUSIC PUBLISHER) PT DIGITAL MASIF SUARA VISUAL (SOUNDFRESH.ID)', __('Syarat dan Ketentuan').' | SoundFresh', __('Syarat dan ketentuan penggunaan layanan SoundFresh.'), 'register.tnc'];

        return ['doc' => $doc, 'heading' => $heading, 'title' => $title, 'description' => $description,
            'canonical' => route($route), 'c' => $this->content($this->stored())];
    }

    /** Public totals for the landing page, recounted at most hourly. */
    public static function stats(): array
    {
        return Cache::remember('landing.stats', 3600, function () {
            $releases = self::publicReleases()->setEagerLoads([])->toBase()->get(['id', 'type', 'primaryartists']);

            return [
                'artists' => $releases->flatMap(fn ($r) => array_column(json_decode((string) $r->primaryartists, true) ?: [], 'name'))
                    ->map(fn ($name) => mb_strtolower(trim((string) $name)))->filter()->unique()->count(),
                'tracks' => DB::table('release_track')->whereIn('release_id', self::publicReleases()->select('id'))->distinct()->count('track_id'),
                'albums' => $releases->where('type', 'album')->count(),
            ];
        });
    }

    public static function artists(Release $release): string
    {
        return collect($release->primaryartists)
            ->map(fn ($a) => is_object($a) ? ($a->name ?? '') : $a)
            ->filter()->implode(', ');
    }
}
