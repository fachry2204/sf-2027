<?php

namespace App\V2\Domains\Publishing\Models;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line in a publishing request's audit trail. See the migration for why
 * publishing_id is not a foreign key.
 */
class PublishingHistory extends Model
{
    protected $fillable = ['publishing_id', 'action', 'message', 'type', 'user_id'];

    /** Staff-only steps. Filtered out of the customer's Request History. */
    public const ADMIN_ONLY = [
        'adminProcessUpload',
        'adminStartUploading',
        'adminBackToProcessUpload',
        'adminEnterPublisherCode',
    ];

    public function publishing(): BelongsTo
    {
        return $this->belongsTo(Publishing::class, 'publishing_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
