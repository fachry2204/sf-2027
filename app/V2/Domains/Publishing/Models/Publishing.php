<?php

namespace App\V2\Domains\Publishing\Models;

use App\Models\Publishing\Publishing as V1Publishing;
use App\V2\Domains\Aggregator\Models\Track;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The v2 view of a publishing request. Extends v1 so v1 notifications, Blade
 * components and admin screens accept it; overrides only what v2 changes.
 */
class Publishing extends V1Publishing
{
    protected $table = 'publishings';

    /** Admin-only progress inside status `review`; customers never see it. */
    public const STAGE_PROCESS_UPLOAD = 'process_upload';
    public const STAGE_UPLOADING = 'uploading';

    // Declared here so the later revert of v1's fillable does not affect v2.
    protected $fillable = [
        'profileid', 'release_id', 'track_id', 'publishing_track_id', 'split_sheet_id', 'songwriters',
        'title', 'other_title', 'sample', 'sync_license_type', 'performer',
        'primaryartists', 'instrumental',
        'duration_minute', 'duration_second', 'genre', 'language', 'region',
        'iswc', 'isrc', 'note', 'accept_terms',
        'published_at', 'due_date', 'status', 'source', 'rejectorid', 'reason',
        'contract_expired_at', 'contract_auto_renew',
    ];

    /** v1 defines no casts() to merge with; safe to declare v2's own. */
    protected function casts(): array
    {
        return ['primaryartists' => 'array', 'instrumental' => 'boolean'];
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class, 'track_id');
    }

    /**
     * The recording described for licensing, when this request has one.
     *
     * Mutually exclusive with track(): PublishingService::save() clears one when
     * it sets the other. Kept as a separate column rather than a morph because
     * v1 reads track_id with a non-polymorphic belongsTo.
     */
    public function publishingTrack(): BelongsTo
    {
        return $this->belongsTo(PublishingTrack::class, 'publishing_track_id');
    }

    public function histories(): HasMany
    {
        // id breaks the tie: several actions can land in the same second, and
        // created_at alone would order them arbitrarily on the timeline.
        return $this->hasMany(PublishingHistory::class, 'publishing_id')
            ->latest()
            ->latest('id');
    }

    /** A profile's requests that are still live: every status except cancelled. */
    public function scopeActiveFor(Builder $query, int $profileId, ?int $exceptId = null): Builder
    {
        return $query->where('profileid', $profileId)
            ->where('status', '!=', 'cancelled')
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId));
    }

    /** Live requests of a profile that hold a catalog track. One profile may hold a track in only one request. */
    public function scopeHoldingTrackFor(Builder $query, int $profileId, ?int $exceptId = null): Builder
    {
        return $query->activeFor($profileId, $exceptId)->whereNotNull('track_id');
    }

    public function splitSheet(): BelongsTo
    {
        return $this->belongsTo(SplitSheet::class, 'split_sheet_id');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(SigningRound::class, 'publishing_id')->orderBy('round_no');
    }

    public function currentRound(): HasOne
    {
        return $this->hasOne(SigningRound::class, 'publishing_id')->latestOfMany('round_no');
    }

    /** The current round's signees (earlier rounds stay reachable via rounds()). */
    public function signees(): HasMany
    {
        return Signee::scopeToCurrentRound($this->hasMany(Signee::class, 'publishingid', 'id'));
    }

    /**
     * Keeps morph relations (statementContract(), publishingContract()) keyed
     * on the same owner_type as v1, so a contract associated through either
     * class stays visible to the other. See Signee::getMorphClass().
     */
    public function getMorphClass()
    {
        return V1Publishing::class;
    }
}
