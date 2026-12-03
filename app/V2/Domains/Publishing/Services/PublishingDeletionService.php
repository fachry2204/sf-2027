<?php

namespace App\V2\Domains\Publishing\Services;

use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Hard delete of a v2 request, at any status.
 *
 * Two things the FK cascade cannot do for us:
 *
 *  1. publishings.split_sheet_id has NO foreign key, and lock_reason is cleared
 *     only by ReviewService or SigningService. Deleting a pending/review request
 *     would otherwise leave the sheet locked forever with no owner left to
 *     unlock it, and the customer could never edit that sheet again.
 *
 *  2. MySQL's ON DELETE CASCADE bypasses Eloquent, so File::delete() — which is
 *     what actually clears the local disk and the FTP backup — never runs for
 *     the signees it removes. Signature images are PII (DI-1), so they are
 *     deleted explicitly, before the cascade fires.
 *
 * An established split sheet is never touched: it has no FK to this record and
 * is reusable data. Nor is its establishment record, whose publishing_id is a
 * plain column — that is the evidence the surviving sheet depends on, and the
 * signatures it owns are no longer owned by these signees.
 */
class PublishingDeletionService
{
    public function __construct(private readonly PublishingTrackService $records)
    {
    }

    public function delete(Publishing $publishing, int $actorId, string $actor = 'admin'): void
    {
        $publishing->load('rounds.signees.signature');

        $context = [
            'actor' => $actor,
            'actor_id' => $actorId,
            'publishing_id' => $publishing->id,
            'title' => $publishing->title,
            'status' => $publishing->status,
            'profile_id' => $publishing->profileid,
            'round_count' => $publishing->rounds->count(),
            // Counts only. The v1 customer delete logs signee emails, which
            // re-introduces the PII the deletion just erased (DI-1 rec. 3).
            'signee_count' => $publishing->rounds->sum(fn ($r) => $r->signees->count()),
        ];

        // Captured before the row goes: the relation is unreadable afterwards.
        $record = $publishing->publishingTrack;

        DB::transaction(function () use ($publishing, $record) {
            // 1. Release the lock this request holds. An established sheet has
            //    no lock to release and must not be touched.
            if ($publishing->split_sheet_id) {
                SplitSheet::whereKey($publishing->split_sheet_id)
                    ->where('state', '!=', 'established')
                    ->update(['lock_reason' => null]);
            }

            // 2. Signature files, via Eloquent so the disk is actually cleared.
            //    The establishing round's signatures are evidence: leave them —
            //    they stay reachable via the establishment roster's
            //    signature_file_id. Every other round's signatures are PII.
            $evidenceRoundId = $this->evidenceRoundId($publishing);

            foreach ($publishing->rounds as $round) {
                if ((int) $round->id === (int) $evidenceRoundId) {
                    continue;
                }
                foreach ($round->signees as $signee) {
                    $signee->signature?->delete();
                }
            }

            // 3. Rounds and signees cascade.
            $publishing->delete();

            // 4. The described recording is shared, so it goes only when this was
            //    the last request using it. Inside the transaction: a failure here
            //    must not leave the request deleted and the record orphaned.
            $this->records->deleteIfUnused($record, (int) $publishing->id);
        });

        Log::info('Publishing request deleted.', $context);
    }

    /**
     * What delete() would destroy, for the confirmation dialog. Same traversal,
     * nothing written. The "kept" values matter as much as the destroyed ones:
     * they are what tell the admin the split sheet survives.
     */
    public function preview(Publishing $publishing): array
    {
        $publishing->load(['rounds.signees.signature', 'splitSheet']);

        $sheet = $publishing->splitSheet;

        return [
            'title' => $publishing->title,
            'status' => $publishing->status,
            'rounds' => $publishing->rounds->count(),
            'signatures' => $publishing->rounds
                ->reject(fn ($r) => (int) $r->id === (int) $this->evidenceRoundId($publishing))
                ->sum(fn ($r) => $r->signees->filter(fn ($s) => $s->signature)->count()),
            'sheet' => $sheet ? [
                'reference' => $sheet->internal_number,
                'outcome' => $sheet->state === 'established' ? 'kept' : 'unlocked',
            ] : null,
        ];
    }

    /** The round whose signatures are evidence (the sheet's establishing round), if any. */
    protected function evidenceRoundId(Publishing $publishing): ?int
    {
        if (! $publishing->split_sheet_id) {
            return null;
        }

        return SplitSheetEstablishment::original()
            ->where('split_sheet_id', $publishing->split_sheet_id)
            ->value('signing_round_id');
    }
}
