<?php

namespace App\V2\Domains\Publishing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Member extends Model
{
    protected $table = 'split_sheet_members';

    protected $fillable = [
        'split_sheet_id',
        'name',
        'role',
        'share',
        'email',
        'ktp_num',
        'phone',
        'publisher',
        'lmk',
    ];

    protected $casts = [
        'share' => 'float',
    ];

    public function splitSheet(): BelongsTo
    {
        return $this->belongsTo(SplitSheet::class, 'split_sheet_id');
    }
}
