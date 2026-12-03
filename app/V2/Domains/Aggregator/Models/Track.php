<?php

namespace App\V2\Domains\Aggregator\Models;

use App\Models\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
/**
 * v1 dependencies
 */
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Track extends Model
{
    protected $fillable = [
        'profileid',
        'title',
        'titlelang',
        'version',
        'genre',
        'subgenre',
        'primaryartists',
        'featuredartists',
        'contributors',
        'productions',
        'songwriters',
        'instrumental',
        'lyrics',
        'lyriclang',
        'explicit',
        'isrc',
        'iswc',
        'duration',
        'sample',
        'split_sheet_id',
    ];

    protected $casts = [
        'primaryartists' => 'array',
        'featuredartists' => 'array',
        'contributors' => 'array',
        'productions' => 'array',
        'songwriters' => 'array',
        'instrumental' => 'boolean',
    ];

    public function releases(): BelongsToMany
    {
        return $this->belongsToMany(Release::class, 'release_track', 'track_id', 'release_id')
            ->withPivot('upc', 'isrc', 'track_order', 'is_existing')
            ->withTimestamps()
            ->orderBy('track_order');
    }

    public function splitSheet(): BelongsTo
    {
        return $this->belongsTo(\App\V2\Domains\Publishing\Models\SplitSheet::class, 'split_sheet_id');
    }

    public function fullFile()
    {
        // @todo: change to v2 file model
        // return $this->morphOne(File::class, 'owner')->where('type', 'full');

        return File::where('owner_id', $this->id)->where('owner_type', 'App\\Models\\Track')->where('type', 'full')->first();
    }

    public function trimmedFile()
    {
        // @todo: change to v2 file model
        // return $this->morphOne(File::class, 'owner')->where('type', 'trimmed');

        return File::where('owner_id', $this->id)->where('owner_type', 'App\\Models\\Track')->where('type', 'trimmed')->first();
    }

    /**
     * Delete the track without touching storage inline.
     *
     * The track's filestorage rows are flagged with deletion_requested_at so the
     * local file and FTP backup are physically removed later by the
     * storage:purge-pending-deletes command. This keeps deletion FTP-independent:
     * an unreachable FTP server never blocks deleting the record.
     */
    public function delete()
    {
        File::query()
            ->where('owner_type', 'App\\Models\\Track')
            ->where('owner_id', $this->getKey())
            ->whereNull('deletion_requested_at')
            ->update(['deletion_requested_at' => now()]);

        return parent::delete();
    }
}
