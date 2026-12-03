<?php

namespace App\V2\Domains\Publishing\Services;

use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;

/**
 * The audit trail for a publishing request, mirroring ReleaseService::recordHistory().
 *
 * Staff edits to a v2 request are deliberately unrestricted, so this is the
 * control on them: not what staff are prevented from doing, but the record of
 * what they did.
 */
class PublishingHistoryService
{
    public function record(Publishing $publishing, string $action, string $message, string $type = 'waiting'): void
    {
        PublishingHistory::create([
            'publishing_id' => $publishing->id,
            'action' => $action,
            'message' => $message,
            'type' => $type,
            // Null for the nightly expiry job, which runs with no authenticated user.
            'user_id' => current_user()?->id,
        ]);
    }
}
