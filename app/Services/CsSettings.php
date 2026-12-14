<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\CarbonInterface;

/** CRM business hours and automatic messages, kept as one JSON value in app_settings. */
class CsSettings
{
    private const KEY = 'crm.settings';

    public static function all(): array
    {
        return (json_decode((string) Setting::read(self::KEY), true) ?: []) + [
            'hours_on' => false,
            'days' => [1, 2, 3, 4, 5],
            'open' => '09:00',
            'close' => '18:00',
            'away' => 'Halo kak, terima kasih sudah menghubungi SoundFresh. Tim kami akan membalas pada jam kerja berikutnya.',
            'ai_mode' => 'off', // off | draft | auto
            'ai_instructions' => 'Kamu asisten layanan SoundFresh. Jawab singkat, ramah, dan sapa dengan "kak". Pakai bahasa yang dipakai pengguna.',
            'ai_knowledge' => '',
            'rating_on' => false,
            'rating' => 'Terima kasih kak. Boleh beri nilai layanan kami? Balas dengan angka 1 (kurang) sampai 5 (sangat baik).',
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
