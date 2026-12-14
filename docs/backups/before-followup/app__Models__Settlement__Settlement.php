<?php

namespace App\Models\Settlement;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Models\User\Profile;
use App\Models\File;

class Settlement extends Model
{
    protected $table = 'settlements';

    protected $fillable = [
        'profileid',
        'type',
        'date',
        'recipient_type',
        'recipient_id',
        'quarter',
        'year',
        'gross',
        'aggregator',
        'subtotal',
        'tax',
        'tax2',
        'total',
        'taxrate',
        'taxrate2',
        'status',
        'skip_carryover_check',
    ];

    /**
     * Where a merged carry-over ended up: the next settlement of the same profile, following the chain
     * until it reaches one that is pending, transferred or still carried over. The merge is not stored
     * on the row, so this is derived (it matches the item-level match in 99% of the real data).
     * Returns [id => ['id', 'status', 'label']] for the merged rows given.
     */
    public static function mergedDestinations($rows): array
    {
        $rows = collect($rows)->filter(fn ($s) => $s->status === 'carried_over' && $s->skip_carryover_check);
        if ($rows->isEmpty()) {
            return [];
        }
        $byProfile = static::whereIn('profileid', $rows->pluck('profileid')->unique())->where('type', 'aggregator')
            ->orderBy('id')->get(['id', 'profileid', 'status', 'skip_carryover_check', 'quarter', 'year'])->groupBy('profileid');

        return $rows->mapWithKeys(function ($row) use ($byProfile) {
            $dest = $row;
            do {
                $dest = $byProfile->get($row->profileid, collect())->firstWhere(fn ($s) => $s->id > $dest->id);
            } while ($dest && $dest->status === 'carried_over' && $dest->skip_carryover_check);

            return [$row->id => $dest ? ['id' => $dest->id, 'status' => $dest->status, 'label' => 'Q' . $dest->quarter . ' ' . $dest->year] : null];
        })->all();
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'settlementid', 'id');
    }

    public function recipient()
    {
        return $this->morphTo();
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profileid');
    }

    public function slip()
    {
        return $this->morphOne(File::class, 'owner')->where('type', 'slip');
    }

    public function tax_invoice()
    {
        return $this->morphOne(File::class, 'owner')->where('type', 'tax');
    }

    public function getSlipUrlAttribute()
    {
        if($this->slip?->disk == 'local') {
            return $this->slip->url;
        }
    }

    public function getTaxInvoiceUrlAttribute()
    {
        if($this->tax_invoice?->disk == 'local') {
            return $this->tax_invoice->url;
        }
    }
}
