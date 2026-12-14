<?php

namespace App\Models\Cs;

use App\Models\User\User;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One WhatsApp contact in CS Online. */
class Conversation extends Model
{
    protected $table = 'cs_conversations';

    protected $fillable = ['phone', 'name', 'user_id', 'assigned_to', 'priority', 'unread_count', 'awaiting_reply', 'last_preview', 'last_message_at', 'status', 'category', 'waiting_since', 'first_response_at', 'resolved_at', 'channel', 'rating', 'rating_asked_at', 'auto_replied_at', 'ai_assigned', 'staff_held_at', 'rating_note'];

    protected $casts = ['staff_held_at' => 'datetime', 'ai_assigned' => 'boolean', 'awaiting_reply' => 'boolean', 'last_message_at' => 'datetime', 'waiting_since' => 'datetime', 'first_response_at' => 'datetime', 'resolved_at' => 'datetime', 'rating_asked_at' => 'datetime', 'auto_replied_at' => 'datetime'];

    /**
     * Staff have the chat: they replied or took it over. It goes back to the AI once the office is
     * closed, except for half an hour after their last move, so someone working late is not talked over.
     */
    public function staffHolds(): bool
    {
        return $this->staff_held_at !== null && (\App\Services\CsSettings::isOpen() || $this->staff_held_at->gt(now()->subMinutes(30)));
    }

    /** Whether the AI answers the next message here. */
    public function aiActive(array $settings): bool
    {
        if ($settings['ai_mode'] === 'off' || $this->status === 'done') {
            return false;
        }

        return $this->ai_assigned || ($settings['ai_mode'] === 'auto' && $this->priority !== 'high' && ! $this->staffHolds());
    }

    /** key => [label, pill colour] */
    public const STATUSES = ['new' => ['New', '#ef4444'], 'open' => ['In progress', '#3b82f6'], 'waiting' => ['Waiting for artist', '#eab308'], 'done' => ['Resolved', '#22c55e']];

    public const CATEGORIES = ['release' => 'Releases', 'royalty' => 'Royalty', 'publishing' => 'Publishing', 'contract' => 'Contract', 'account' => 'Account & verification', 'other' => 'Other'];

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

    /** Web chats have no phone number; their `phone` column only keys the account. */
    public function contactLabel(): string
    {
        return $this->channel === 'web' ? ($this->user?->email ?? 'Web') : '+'.$this->phone;
    }

    public function displayName(): string
    {
        return $this->user?->profile?->full_name ?: ($this->name ?: '+'.$this->phone);
    }

    /** First name for "Kak ...": null when we only have a number or emoji. */
    public function greetingName(): ?string
    {
        $name = $this->user?->profile?->firstname ?: strtok((string) ($this->user?->name ?: $this->name), ' ');
        $name = trim(preg_replace('/[^\pL\pM .\'-]/u', '', (string) $name), " .'-");

        return $name !== '' ? Str::title(Str::limit($name, 30, '')) : null;
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/[^\pL\s]/u', '', $this->displayName())));
        $letters = mb_strtoupper(mb_substr($words[0] ?? '', 0, 1).mb_substr($words[1] ?? '', 0, 1));

        return $letters !== '' ? $letters : '#';
    }
}
