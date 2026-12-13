<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * KPI targets set by the admin (app_settings "kpi.*"), compared with the real figures.
 * Report figures follow the period picked on the page; activity figures use the last three full months.
 */
class KpiService
{
    /** key => [service, label, unit, lower is better] */
    public const KPIS = [
        'streams' => ['aggregator', 'Streams per month', 'number', false],
        'revenue' => ['aggregator', 'System revenue per month', 'rupiah', false],
        'releases' => ['aggregator', 'New releases per month', 'number', false],
        'users' => ['aggregator', 'New users per month', 'number', false],
        'stuck' => ['aggregator', 'Releases held up (Pending + Revision)', 'number', true],
        'pub_requests' => ['publishing', 'Publishing requests per month', 'number', false],
        'pub_completion' => ['publishing', 'Publishing requests completed', 'percent', false],
        'pub_penetration' => ['publishing', 'Publishing penetration', 'percent', false],
    ];

    public static function rules(): array
    {
        return array_map(fn ($k) => ['nullable', 'integer', 'min:0', $k[2] === 'percent' ? 'max:100' : 'max:1000000000000'], self::KPIS);
    }

    /** An empty field removes that target. */
    public function save(array $input): void
    {
        foreach (array_keys(self::KPIS) as $key) {
            $value = $input[$key] ?? null;
            $value === null || $value === ''
                ? Setting::where('key', "kpi.$key")->delete()
                : Setting::updateOrCreate(['key' => "kpi.$key"], ['value' => (string) (int) $value]);
        }
    }

    /** @param array $d the figures from AnalyticsService::build() */
    public function report(array $d): array
    {
        $targets = Setting::where('key', 'like', 'kpi.%')->pluck('value', 'key');
        $actual = $this->actual($d);

        $rows = [];
        foreach (self::KPIS as $key => [$service, $label, $unit, $lower]) {
            $now = $actual[$key];
            $target = isset($targets["kpi.$key"]) ? (int) $targets["kpi.$key"] : null;
            $done = null;
            if ($target !== null) {
                $done = $lower
                    ? ($now <= $target ? 100 : (int) floor($target / $now * 100))
                    : ($target == 0 ? 100 : (int) floor($now / $target * 100));
            }
            $gap = $target === null ? 0 : max(0, $lower ? $now - $target : $target - $now);
            $rows[$service][] = [
                'key' => $key, 'label' => __($label), 'unit' => $unit, 'lower' => $lower,
                'now' => $now, 'target' => $target, 'done' => $done, 'gap' => $gap,
                'suggested' => (int) ($lower ? ceil($now / 2) : ($unit === 'percent' ? min(100, ceil($now + 10)) : ceil($now * 1.1))),
                'level' => $done === null ? null : ($done >= 100 ? 'good' : ($done >= 80 ? 'warn' : 'bad')),
                'steps' => $done !== null && $done < 100 ? $this->steps($key, $gap, $d) : [],
            ];
        }

        return $rows;
    }

    private function actual(array $d): array
    {
        $months = max(1, $d['monthly']->count());
        $window = [now()->startOfMonth()->subMonths(3), now()->startOfMonth()->subSecond()];
        $perMonth = fn (string $table) => (int) round(DB::table($table)->whereBetween('created_at', $window)->count() / 3);

        return [
            'streams' => (int) round($d['revenue']['streams'] / $months),
            'revenue' => (int) round($d['revenue']['system'] / $months),
            'releases' => $perMonth('releases'),
            'users' => $perMonth('user_profiles'),
            'stuck' => (int) $d['catalog']['stuck'],
            'pub_requests' => $perMonth('publishings'),
            'pub_completion' => (float) $d['publishing']['completion'],
            'pub_penetration' => (float) $d['publishing']['penetration'],
        ];
    }

    /** What to do to close the gap, filled with the current figures. */
    private function steps(string $key, float $gap, array $d): array
    {
        $n = fn ($v) => number_format((float) $v, 0, ',', '.');
        $platform = collect($d['platforms'])->first()->name ?? '-';
        $country = collect($d['countries'])->first()->name ?? '-';
        $idle = $n($d['users']['inactive90']);
        $waiting = $n(max(0, $d['funnel']['verified'] - $d['funnel']['released']));
        $noPublishing = $n(max(0, $d['users']['features']['aggregator'] - $d['users']['features']['publishing']));
        $unfinished = $n(max(0, $d['publishing']['total'] - $d['publishing']['completed']));
        $weekly = $n(ceil($gap / 4));

        return match ($key) {
            'streams' => [
                __('Find :n more streams a week.', ['n' => $weekly]),
                __('Pitch new releases to playlists on :p and promote in :c.', ['p' => $platform, 'c' => $country]),
                __('Ask the :n artists with no release in 90 days to release again.', ['n' => $idle]),
            ],
            'revenue' => [
                __('Put promotion behind :p, the biggest platform.', ['p' => $platform]),
                __('Turn on YouTube Content ID and short-video distribution for eligible tracks.'),
                __('Settle unmatched report rows so that no income is left out.'),
            ],
            'releases' => [
                __('Find :n more releases a week.', ['n' => $weekly]),
                __(':n verified users have not released yet: send them a first-release guide.', ['n' => $waiting]),
                __('Ask the :n artists with no release in 90 days to release again.', ['n' => $idle]),
            ],
            'users' => [
                __('Find :n more sign-ups a week.', ['n' => $weekly]),
                __('Publish how-to-release content on TikTok and Instagram with a sign-up link.'),
                __('Run an artist referral programme with music communities and campuses.'),
            ],
            'stuck' => [
                __('Clear :n held-up releases: review the oldest first.', ['n' => $n($gap)]),
                __('Send artists one clear list of what to revise, by WhatsApp.'),
            ],
            'pub_requests' => [
                __('Find :n more publishing requests a week.', ['n' => $weekly]),
                __(':n aggregator users do not use publishing yet: invite them from the dashboard and by email.', ['n' => $noPublishing]),
                __('Hold a short webinar on writer royalties and split sheets.'),
            ],
            'pub_completion' => [
                __(':n requests are not completed: finish the oldest first.', ['n' => $unfinished]),
                __('Remind signees whose split sheet is still unsigned.'),
            ],
            'pub_penetration' => [
                __(':n aggregator users do not use publishing yet: invite them from the dashboard and by email.', ['n' => $noPublishing]),
                __('Offer publishing right after an artist\'s first release goes live.'),
            ],
        };
    }
}
