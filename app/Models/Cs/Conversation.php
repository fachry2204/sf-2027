<?php

namespace App\Models\Cs;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One WhatsApp contact in CS Online. */
class Conversation extends Model
{
    protected $table = 'cs_conversations';

    protected $fillable = ['phone', 'name', 'user_id', 'assigned_to', 'priority', 'unread_count', 'awaiting_reply', 'last_preview', 'last_message_at'];

    protected $casts = ['awaiting_reply' => 'boolean', 'last_message_at' => 'datetime'];

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'conversation_id');
    }

    /** The artist account whose profile phone matches this number. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function displayName(): string
    {
        return $this->user?->profile?->full_name ?: ($this->name ?: '+'.$this->phone);
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^\pL\s]/u', '', $this->displayName())));
        $letters = mb_strtoupper(mb_substr($words[0] ?? '', 0, 1).mb_substr($words[1] ?? '', 0, 1));

        return $letters !== '' ? $letters : '#';
    }
}
