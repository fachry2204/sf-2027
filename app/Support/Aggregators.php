<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Aggregators the platform works with, managed in Settings. The list lives in the database.
 * An entry with 'columns' is read by those column names; one without uses the report reader of its slug.
 */
class Aggregators
{
    /** Slugs that have their own report reader in ReportService; a new aggregator never takes one. */
    public const READERS = ['believe', 'soundon', 'lokamusik'];

    /** Report field => whether the Excel file must have it. */
    public const FIELDS = [
        'reporting_month' => true, 'sales_month' => true, 'platform' => true, 'region' => true,
        'artist_name' => true, 'track_title' => true, 'upc' => true, 'isrc' => true,
        'quantity' => true, 'net_revenue' => true,
        'release_title' => false, 'label_name' => false, 'sales_type' => false, 'currency_code' => false,
    ];

    /** @return array<string, array{name: string, columns?: array<string, string>}> by slug */
    public static function list(): array
    {
        return json_decode(Setting::read('aggregators', '{}'), true) ?: [];
    }

    /** @return array<string, string> slug => name */
    public static function all(): array
    {
        return array_map(fn ($a) => $a['name'], self::list());
    }

    /** @param array<string, array{name: string, columns?: array<string, string>}> $list */
    public static function save(array $list): void
    {
        Setting::write('aggregators', json_encode($list));
    }
}
