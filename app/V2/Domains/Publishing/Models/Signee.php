<?php

namespace App\V2\Domains\Publishing\Models;

/** v1 dependency: deliberate — getMorphClass() below pins morph identity to v1. */
use App\Models\Publishing\Signee as V1Signee;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Signee extends V1Signee
{
    protected $fillable = [
        'token',
        'profileid',
        'full_name',
        'email',
        'ktp_num',
        'phone',
        'publisher',
        'lmk',
        'role',
        'share',
        'status',
        'accept_terms',
        'accepted_at',
        'signing_round_id',
    ];

    public function publishing(): BelongsTo
    {
        return $this->belongsTo(Publishing::class, 'publishingid');
    }

    /**
     * A morphOne/morphTo (signature(), contract()) keys its `owner_type` column
     * on this. Left at the default, a v2 instance would store/query a different
     * class name than a v1 instance of the same row, so a signature attached by
     * this class would be invisible to v1 code reading the same row. Pinning it
     * to the v1 class keeps every morph relation on a signee identity-stable
     * regardless of which class touches it.
     */
    public function getMorphClass()
    {
        return V1Signee::class;
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(SigningRound::class, 'signing_round_id');
    }

    /**
     * Set only when STAFF recorded this signature for the songwriter.
     *
     * Deliberately absent from $fillable: SigningService::approve() forceFills
     * both attribution columns, and the only other place a Signee is constructed
     * takes a request-derived array (PublishingService::submit).
     */
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    /**
     * Keep only signees of their request's latest round. Rows without a round
     * (v1) always pass. Shared with v1 Publishing::signees() so admin screens
     * never show or notify an earlier round's signees.
     *
     * @param HasMany<Signee, *> $relation
     * @return HasMany<Signee, *>
     */
    public static function scopeToCurrentRound(HasMany $relation): HasMany
    {
        return $relation->where(fn ($q) => $q
            ->whereNull('publishing_signees.signing_round_id')
            ->orWhereIn('publishing_signees.signing_round_id', function ($sub) {
                $sub->selectRaw('max(r.id)')
                    ->from('publishing_signing_rounds as r')
                    ->groupBy('r.publishing_id');
            }));
    }
}
