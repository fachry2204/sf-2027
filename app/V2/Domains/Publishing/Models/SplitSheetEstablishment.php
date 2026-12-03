<?php

namespace App\V2\Domains\Publishing\Models;

use App\Models\File;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Evidence of how a split sheet came to be established: the roster as agreed,
 * who approved it, and the signature images.
 *
 * Owned by the sheet, not by the request. See the table's migration for why.
 */
class SplitSheetEstablishment extends Model
{
    protected $fillable = [
        'split_sheet_id',
        'publishing_id',
        'signing_round_id',
        'kind',
        'established_by',
        'established_at',
        'roster',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'roster' => 'array',
            'established_at' => 'datetime',
        ];
    }

    public function splitSheet(): BelongsTo
    {
        return $this->belongsTo(SplitSheet::class, 'split_sheet_id');
    }

    /**
     * Signature images, re-owned here at approval so the FK cascade on
     * publishing_signees cannot take them when the request is deleted.
     */
    public function signatures(): MorphMany
    {
        return $this->morphMany(File::class, 'owner')->where('type', 'signature');
    }

    /**
     * The row written at approval — the one that carries a signing round and owns
     * the signature files. An amendment never does, so anything resolving
     * signatures must filter on this and not simply take the latest row.
     */
    public function scopeOriginal($query)
    {
        return $query->where('kind', 'established');
    }

    /** A staff amendment: the roster as it stands now, with nobody's signature on it. */
    public function scopeAmendment($query)
    {
        return $query->where('kind', 'amended');
    }
}
