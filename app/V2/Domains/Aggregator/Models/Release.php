<?php

namespace App\V2\Domains\Aggregator\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * v1 dependencies
 */
use App\Models\File;
use App\Models\ReleaseHistory;

class Release extends Model
{
    protected $fillable = [
        'profileid',
        'type',
        'tracknum',
        'title',
        'titlelang',
        'primaryartists',
        'recordlabel',
        'version',
        'genre',
        'subgenre',
        'released',
        'releaseddate',
        'upc',
        'aggregator',
        'status',
        'reason',
        'releaseon',
        'tiktok_ytmusic_rerelease_date',
        'delete_by',
        'previous_rejected_status',
        'verified_at',
        'contract_expired_at',
        'contract_auto_renew',
    ];

    protected $casts = [
        'primaryartists' => 'array',
        'released' => 'boolean',
        'releaseddate' => 'date',
        'releaseon' => 'date',
        'delete_by' => 'date',
        'verified_at' => 'datetime',
        'contract_expired_at' => 'date',
        'contract_auto_renew' => 'boolean',
    ];

    /** Only rows owned by this profile. Mutable statuses only. */
    public function scopeOwnedBy(Builder $query, int $profileId): Builder
    {
        return $query->where('profileid', $profileId)
                     ->whereIn('status', ['draft', 'rejected']);
    }

    public function tracks(): BelongsToMany
    {
        return $this->belongsToMany(Track::class, 'release_track', 'release_id', 'track_id')
            ->withPivot('upc', 'isrc', 'track_order', 'is_existing')
            ->withTimestamps()
            ->orderBy('track_order');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ReleaseHistory::class, 'release_id', 'id')->latest();
    }

    public function getCoverAttribute()
    {
        // @todo: change to v2 file model
        
        return File::where('owner_id', $this->id)
            ->where('owner_type', 'App\\Models\\Release')
            ->where('type', 'cover')
            ->first();
    }

    public function getIplAttribute()
    {
        return File::where('owner_id', $this->id)
            ->where('owner_type', 'App\\Models\\Release')
            ->where('type', 'ipl')
            ->first();
    }

    public function getThumbnailAttribute()
    {
        return File::where('owner_id', $this->id)
            ->where('owner_type', 'App\\Models\\Release')
            ->where('type', 'thumbnail')
            ->first();
    }
}
