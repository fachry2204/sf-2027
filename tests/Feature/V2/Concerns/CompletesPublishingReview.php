<?php

namespace Tests\Feature\V2\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Approval is now the last of the admin-only review stages. Tests about what
 * approval DOES (establish the sheet, evidence, notifications) skip the earlier
 * stages, which PublishingReviewStageTest covers on their own.
 */
trait CompletesPublishingReview
{
    /**
     * Puts a request under review at uploading and returns the complete PUT
     * arguments: `->put(...$this->completion($id))`. A request not under review
     * is left alone, so refusal tests still see the refusal.
     */
    protected function completion(int|string $id, string $code = 'PUB-001'): array
    {
        DB::table('publishings')
            ->where('id', $id)
            ->where('status', 'review')
            ->update(['review_stage' => 'uploading']);

        return [route('v2.admin.publishing.complete', $id), ['publisher_code' => $code]];
    }
}
