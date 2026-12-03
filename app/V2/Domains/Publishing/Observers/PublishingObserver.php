<?php

namespace App\V2\Domains\Publishing\Observers;

use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Services\PublishingTrackService;
use Illuminate\Validation\ValidationException;

/**
 * Invariants and side effects of a v2 request's status TRANSITION.
 *
 * Admin may reach `completed` through ReviewService::complete() or through a raw
 * status write, and both must produce the same result — so the hooks live on the
 * transition, not on one of the callers.
 *
 * saved(): the single place a completed request acquires its recording record.
 * Writes back with saveQuietly() so setting publishing_track_id cannot re-enter
 * this observer.
 */
class PublishingObserver
{
    public function __construct(private readonly PublishingTrackService $records)
    {
    }

    public function saving(Publishing $publishing): void
    {
        if (! $publishing->isDirty('status')) {
            return;
        }

        // Completing from review needs the code the publisher issued. Enforced on
        // the transition, not in one form, so no path can skip it.
        if ($publishing->status === 'completed'
            && $publishing->getOriginal('status') === 'review'
            && blank($publishing->publisher_code)) {
            throw ValidationException::withMessages([
                'publisher_code' => [__('Enter the publisher code before completing this request.')],
            ]);
        }

        // review_stage only means something while status is review. Any status
        // change — reject, resubmit, signing completing, raw override — starts it
        // over. publisher_code is kept for the next review.
        $publishing->review_stage = null;
    }

    public function saved(Publishing $publishing): void
    {
        if (! $publishing->wasChanged('status') || $publishing->status !== 'completed') {
            return;
        }

        $this->records->createOrLinkFor($publishing, $publishing->splitSheet);
    }
}
