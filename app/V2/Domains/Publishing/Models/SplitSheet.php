<?php

namespace App\V2\Domains\Publishing\Models;

use App\Models\User\Profile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SplitSheet extends Model
{
    protected $fillable = [
        'profileid',
        'title',
        'internal_number',
        'track_id',
        'iswc',
        'state',
        'lock_reason',
    ];

    public function members(): HasMany
    {
        return $this->hasMany(Member::class, 'split_sheet_id');
    }

    /**
     * Who the sheet belongs to.
     *
     * The column existed without a relation, so `$sheet->profile` resolved to
     * null through __get rather than erroring — the owner's name would simply
     * never have appeared anywhere.
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profileid');
    }
}
