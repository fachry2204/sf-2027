<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\CarbonInterface;

/** CRM business hours and automatic messages, kept as one JSON value in app_settings. */
class CsSettings
{
    private const KEY = 'crm.settings';

    private const RATING = "Halo kak, percakapan ini sudah kami tandai selesai. Kalau masih ada yang ingin ditanyakan soal rilisan, publishing, atau royalti, silakan chat kami lagi kapan saja.\n\n"
                ."Boleh bantu kami dengan menilai layanan tadi? Pilih 1 bintang (kurang) sampai 5 bintang (sangat baik). Di web cukup ketuk bintangnya, di WhatsApp balas dengan angka 1 sampai 5. Terima kasih ya kak!";

    /** Saved along with the other settings before it was reworded, so still "not chosen". */
    private const OLD_RATING = 'Terima kasih kak. Boleh beri nilai layanan kami? Balas dengan angka 1 (kurang) sampai 5 (sangat baik).';

    public static function all(): array
    {
        $saved = json_decode((string) Setting::read(self::KEY), true) ?: [];
        if (($saved['rating'] ?? null) === self::OLD_RATING) {
            unset($saved['rating']);
        }

        return $saved + [
            'hours_on' => false,
            'days' => [1, 2, 3, 4, 5],
            'open' => '09:00',
            'close' => '18:00',
            'away' => 'Halo kak, terima kasih sudah menghubungi SoundFresh. Tim kami akan membalas pada jam kerja berikutnya.',
            'ai_mode' => 'off', // off | draft | auto
            'ai_instructions' => 'Kamu asisten layanan SoundFresh. Jawab singkat, ramah, dan sapa dengan "kak". Pakai bahasa yang dipakai pengguna.',
            'ai_knowledge' => '',
            'rating_on' => false,
            'rating' => self::RATING,
        ];
    }

    public static function save(array $data): void
    {
        // Each settings form sends only its own fields.
        Setting::write(self::KEY, json_encode($data + self::all()));
    }

    /** Hours are Jakarta time (WIB), whatever the server clock says. */
    public static function isOpen(?CarbonInterface $at = null): bool
    {
        $s = self::all();
        $at = ($at ?? now())->copy()->setTimezone('Asia/Jakarta');
        $time = $at->format('H:i');

        return in_array($at->dayOfWeekIso, array_map('intval', $s['days']), true) && $time >= $s['open'] && $time < $s['close'];
    }
}
