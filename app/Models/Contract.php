<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

use App\Models\Publishing\Publishing;
use App\Models\User\Profile;

use App\Services\ContractService;

class Contract extends Model
{
    protected $fillable = [
        'type',
        'year',
        'month',
        'number',
        'docnum',
        'owner_type',
        'owner_id',
        'profileid',
        'sort',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profileid');
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function file()
    {
        return $this->morphOne(File::class, 'owner');
    }

    /**
     * What the document covers, for a list the customer reads.
     *
     * A contract raised from one publishing request covers that song. One
     * raised against the profile covers the catalogue: since the 2025 revision
     * the songs are listed in the Lampiran, not in the agreement itself.
     */
    public function getSubjectAttribute(): string
    {
        $owner = $this->owner;

        if ($owner instanceof Publishing) {
            return $owner->title;
        }

        return $owner?->publishing?->title ?? __('All registered songs');
    }

    public function delete()
    {
        $this->file?->delete();
        return parent::delete();
    }
}
