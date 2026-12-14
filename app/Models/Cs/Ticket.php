<?php

namespace App\Models\Cs;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A problem that takes longer than one reply. */
class Ticket extends Model
{
    protected $table = 'cs_tickets';

    protected $fillable = ['conversation_id', 'user_id', 'subject', 'description', 'category', 'priority', 'status', 'assigned_to', 'due_on', 'resolved_at'];

    protected $casts = ['due_on' => 'date', 'resolved_at' => 'datetime'];

    /** key => [label, pill colour] */
    public const STATUSES = ['open' => ['In progress', '#3b82f6'], 'waiting' => ['Waiting for artist', '#eab308'], 'done' => ['Resolved', '#22c55e']];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', '!=', 'done')->whereDate('due_on', '<', now('Asia/Jakarta')->toDateString());
    }
}
