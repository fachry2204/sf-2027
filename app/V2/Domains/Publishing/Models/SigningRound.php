<?php

namespace App\V2\Domains\Publishing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One signing round of a publishing request. A resubmit after rejection opens
 * the next round; earlier rounds and their signees stay as the audit trail.
 */
class SigningRound extends Model
{
    protected $table = 'publishing_signing_rounds';

    protected $fillable = [
        'publishing_id',
        'split_sheet_id',
        'round_no',
        'status',
        'opened_at',
        'due_date',
        'closed_at',
        'rejected_by_signee_id',
        'reason',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'due_date' => 'date',
        'closed_at' => 'datetime',
    ];

    public function publishing(): BelongsTo
    {
        return $this->belongsTo(Publishing::class, 'publishing_id');
    }

    public function splitSheet(): BelongsTo
    {
        return $this->belongsTo(SplitSheet::class, 'split_sheet_id');
    }

    public function signees(): HasMany
    {
        return $this->hasMany(Signee::class, 'signing_round_id');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(Signee::class, 'rejected_by_signee_id');
    }
}
