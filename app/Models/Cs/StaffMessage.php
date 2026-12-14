<?php

namespace App\Models\Cs;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffMessage extends Model
{
    protected $table = 'cs_staff_messages';

    protected $fillable = ['from_id', 'to_id', 'body', 'reply_to_id', 'conversation_id', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_id');
    }

    public function quoted(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function scopeBetween($query, int $a, int $b)
    {
        return $query->where(fn ($q) => $q->where(['from_id' => $a, 'to_id' => $b])->orWhere(fn ($w) => $w->where(['from_id' => $b, 'to_id' => $a])));
    }
}
