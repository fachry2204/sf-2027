<?php

namespace App\V2\Domains\Common\Helpers;

class ShareHelper
{
    /**
     * True when the songwriter shares sum to 100 (±0.01 tolerance for float drift).
     */
    public static function totalEqualsHundred(array $entries): bool
    {
        $total = 0;
        foreach ($entries as $entry) {
            $total += (float) ($entry['share'] ?? 0);
        }
        return abs($total - 100) < 0.01;
    }

    /**
     * "Ayu 50%, Bima 25%" — the roster line that both a sheet amendment and a
     * signing-roster edit put in publishing_histories.
     *
     * One implementation because the two appear side by side in the same
     * history, and two copies would drift into reading differently.
     *
     * @param  iterable<int, array{name: ?string, share: mixed}>  $rows
     */
    public static function rosterLine(iterable $rows): string
    {
        $rows = collect($rows);

        if ($rows->isEmpty()) {
            return '(none)';
        }

        return $rows->map(fn ($r) => sprintf(
            '%s %s%%',
            $r['name'] ?? '(unnamed)',
            rtrim(rtrim(number_format((float) ($r['share'] ?? 0), 2), '0'), '.'),
        ))->implode(', ');
    }
}
