<?php

namespace App\V2\Domains\Publishing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A recording described in a publishing request.
 *
 * See the table's migration for why this is not a `tracks` row: publishing data
 * is user-typed and must never reach royalty matching, which keys on tracks.isrc.
 */
class PublishingTrack extends Model
{
    protected $fillable = [
        'profileid',
        'split_sheet_id',
        'publishing_id',
        'title',
        'other_title',
        'primaryartists',
        'instrumental',
        'duration',
        'genre',
        'language',
        'isrc',
        'iswc',
        'sample',
    ];

    protected $casts = [
        'primaryartists' => 'array',
        'instrumental' => 'boolean',
    ];

    public function splitSheet(): BelongsTo
    {
        return $this->belongsTo(SplitSheet::class, 'split_sheet_id');
    }

    public function publishings(): HasMany
    {
        return $this->hasMany(Publishing::class, 'publishing_track_id');
    }

    /** Performer names, mirroring TrackService::performer(). */
    public function performer(): string
    {
        $names = [];

        foreach (($this->primaryartists ?? []) as $artist) {
            if (is_array($artist) && ! empty($artist['name'])) {
                $names[] = $artist['name'];
            }
        }

        return implode(', ', $names);
    }

    /**
     * The single definition of ISRC identity for the whole system.
     *
     * PublishingService::normalizeIsrc() delegates here: two copies of the rule
     * that decides identity would let the unique index and the duplicate guard
     * disagree about what "already exists" means.
     */
    public static function normalizeIsrc(?string $isrc): string
    {
        return str_replace(['-', ' '], '', strtoupper(trim((string) $isrc)));
    }
}
