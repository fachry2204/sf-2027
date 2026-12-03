<?php

namespace App\V2\Domains\Publishing\Services;

use App\Models\User\User;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Models\SigningRound;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Models\SplitSheetEstablishment;
use App\V2\Domains\Publishing\Notifications\CustomerAdminRejected;
use App\V2\Domains\Publishing\Notifications\CustomerApproved;
use App\V2\Domains\Publishing\Notifications\GuestAdminRejected;
use App\V2\Domains\Publishing\Notifications\GuestApproved;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The admin's work on a v2 request under review.
 *
 * While status is `review` the admin moves the request through admin-only
 * stages (review_stage): process upload, start uploading, then enter the
 * code the publisher issued. The customer sees none of it: status stays
 * `review` until complete().
 *
 * Completion is the moment the signed list becomes the established split sheet;
 * rejection releases the sheet unchanged so it can be corrected and resubmitted.
 * No contracts: v2 has its own contract flow.
 */
class ReviewService
{
    public function __construct(
        private readonly SplitSheetService $sheets,
        private readonly PublishingHistoryService $history,
    ) {
    }

    public function processUpload(Publishing $publishing, User $admin): void
    {
        $this->moveStage($publishing, $admin, null, Publishing::STAGE_PROCESS_UPLOAD,
            'adminProcessUpload', 'Upload processing started by admin');
    }

    public function startUploading(Publishing $publishing, User $admin): void
    {
        $this->moveStage($publishing, $admin, Publishing::STAGE_PROCESS_UPLOAD, Publishing::STAGE_UPLOADING,
            'adminStartUploading', 'Upload started by admin');
    }

    public function backToProcessUpload(Publishing $publishing, User $admin): void
    {
        $this->moveStage($publishing, $admin, Publishing::STAGE_UPLOADING, Publishing::STAGE_PROCESS_UPLOAD,
            'adminBackToProcessUpload', 'Returned to process upload by admin');
    }

    /**
     * Enter the publisher's code and complete the request.
     *
     * The code is written in the same save as status=completed: the observer
     * refuses review -> completed without one, and this is the normal path past
     * that guard.
     */
    public function complete(Publishing $publishing, User $admin, string $code): void
    {
        // Reusing an established sheet opens no signing round; complete just
        // finishes the request against the sheet it already points at.
        if ($publishing->rounds()->doesntExist() && $publishing->split_sheet_id) {
            $publishing = DB::transaction(function () use ($publishing, $code) {
                $publishing = Publishing::whereKey($publishing->id)->lockForUpdate()->firstOrFail();
                $sheet = SplitSheet::whereKey($publishing->split_sheet_id)->lockForUpdate()->firstOrFail();

                if ($sheet->state !== 'established' || $publishing->status !== 'review') {
                    throw ValidationException::withMessages(['status' => [__('Only a request under review can be approved or rejected.')]]);
                }

                $this->assertStage($publishing, Publishing::STAGE_UPLOADING);

                $publishing->forceFill(['status' => 'completed', 'publisher_code' => $code])->save();

                return $publishing;
            });

            $this->recordCompletion($publishing, $code);

            $publishing->load('requestor.user');
            Notification::send($publishing->requestor, new CustomerApproved($publishing));

            return;
        }

        [$publishing, $round, $sheetId] = DB::transaction(function () use ($publishing, $admin, $code) {
            [$publishing, $round] = $this->lockForReview($publishing);

            $this->assertStage($publishing, Publishing::STAGE_UPLOADING);

            $sheet = $round->split_sheet_id
                ? SplitSheet::whereKey($round->split_sheet_id)->lockForUpdate()->firstOrFail()
                : null;

            if (! $sheet) {
                $sheet = $this->sheets->createEstablishedFor($publishing, $this->roster($round));
                $round->forceFill(['split_sheet_id' => $sheet->id])->save();
            } elseif ($sheet->state !== 'established') {
                $this->sheets->establish($sheet, $this->roster($round));
            }
            // An already-established sheet (signing was skipped) stays as it is.

            $publishing->forceFill([
                'status' => 'completed',
                'split_sheet_id' => $sheet->id,
                'publisher_code' => $code,
            ])->save();

            $this->recordEstablishment($publishing, $round, $sheet, $admin);

            return [$publishing, $round, $sheet->id];
        });

        $this->recordCompletion($publishing, $code);

        Log::info('Publishing request approved; split sheet established.', [
            'admin_id' => $admin->id,
            'publishing_id' => $publishing->id,
            'round_id' => $round->id,
            'sheet_id' => $sheetId,
        ]);

        $publishing->load('requestor.user', 'signees');
        Notification::send($publishing->requestor, new CustomerApproved($publishing));
        foreach ($this->otherSignees($publishing) as $signee) {
            $signee->sendNotification(new GuestApproved($signee));
        }
    }

    /**
     * Reject at any state except `completed`.
     *
     * Widened from review-only: staff must be able to stop a request wherever it
     * has got to. This is also the only action that releases a split sheet held
     * by an open signing round, which is what makes a mid-flight amendment
     * possible at all — reject, amend, then start signing again.
     */
    public function reject(Publishing $publishing, User $admin, string $reason): void
    {
        [$publishing, $round, $wasAlreadyRejected] = DB::transaction(function () use ($publishing, $reason) {
            [$publishing, $round] = $this->lockForReject($publishing);

            $alreadyRejected = $publishing->status === 'rejected';

            // Null for a draft, which has no round at all.
            if ($round) {
                // A round that closed with its OWN distinct ending — expired,
                // cancelled, rejected by a songwriter, or already admin_rejected —
                // keeps it. Overwriting would rewrite audit data with a later,
                // unrelated action: an expired request formally rejected months on
                // would stop showing that it lapsed. `open` and `completed` are
                // both genuine transitions into admin_rejected: mid-signing, and
                // the original review case.
                if (in_array($round->status, ['open', 'completed'], true)) {
                    // Live tokens: without this a songwriter who has not signed
                    // could still open their link and sign a rejected request.
                    // close() does this; reject() never had to, because at `review`
                    // there are no pending signees left.
                    $round->signees()->where('status', 'pending')->update(['status' => 'cancelled']);

                    $round->forceFill(['status' => 'admin_rejected', 'reason' => $reason])->save();
                }

                // Released unchanged; an established sheet (signing was skipped) has no lock to release.
                // Unconditional on round status: releasing an already-released lock is a no-op.
                if ($round->split_sheet_id) {
                    SplitSheet::whereKey($round->split_sheet_id)
                        ->where('state', '!=', 'established')
                        ->update(['lock_reason' => null]);
                }
            }

            $publishing->forceFill(['status' => 'rejected', 'reason' => $reason, 'rejectorid' => null])->save();

            return [$publishing, $round, $alreadyRejected];
        });

        $this->history->record($publishing, 'adminReject', 'Request rejected by admin: '.$reason, 'rejected');

        Log::info('Publishing request rejected by admin.', [
            'admin_id' => $admin->id,
            'publishing_id' => $publishing->id,
            'round_id' => $round?->id,
            'sheet_id' => $round?->split_sheet_id,
            're_rejected' => $wasAlreadyRejected,
        ]);

        // Correcting the reason on an already-rejected request must not tell
        // everyone a second time that it was refused. The history entry above
        // still records that it happened.
        if ($wasAlreadyRejected) {
            return;
        }

        $publishing->load('requestor.user', 'signees');
        Notification::send($publishing->requestor, new CustomerAdminRejected($publishing));
        foreach ($this->otherSignees($publishing) as $signee) {
            $signee->sendNotification(new GuestAdminRejected($signee));
        }
    }

    /**
     * Locks the request and its current round for rejection.
     *
     * Deliberately weaker than lockForReview(): staff may reject at any point in
     * a request's life, so there may be no round at all (a draft) or an OPEN one
     * (a request still collecting signatures).
     *
     * `completed` is the one refusal. Its split sheet is established, its
     * evidence is written, and other requests may already price off it —
     * rejecting it would leave a refused request whose split is live and paying
     * out.
     */
    protected function lockForReject(Publishing $publishing): array
    {
        $publishing = Publishing::whereKey($publishing->id)->lockForUpdate()->firstOrFail();
        $round = $publishing->currentRound()->lockForUpdate()->first();

        if ($publishing->status === 'completed') {
            throw ValidationException::withMessages([
                'status' => [__('An approved request cannot be rejected. Its split sheet is already established.')],
            ]);
        }

        return [$publishing, $round];
    }

    /**
     * One admin-only stage step. Locked so two admins clicking at once cannot
     * both pass the stage check; the second sees the stage already moved.
     */
    protected function moveStage(
        Publishing $publishing,
        User $admin,
        ?string $from,
        string $to,
        string $action,
        string $message,
    ): void {
        $publishing = DB::transaction(function () use ($publishing, $from, $to) {
            $publishing = Publishing::whereKey($publishing->id)->lockForUpdate()->firstOrFail();

            if ($publishing->status !== 'review') {
                throw ValidationException::withMessages(['status' => [__('This step is not available at the current stage.')]]);
            }

            $this->assertStage($publishing, $from);

            $publishing->forceFill(['review_stage' => $to])->save();

            return $publishing;
        });

        $this->history->record($publishing, $action, $message);

        Log::info('Publishing review stage changed.', [
            'admin_id' => $admin->id,
            'publishing_id' => $publishing->id,
            'from' => $from,
            'to' => $to,
        ]);
    }

    protected function assertStage(Publishing $publishing, ?string $expected): void
    {
        if ($publishing->review_stage !== $expected) {
            throw ValidationException::withMessages(['status' => [__('This step is not available at the current stage.')]]);
        }
    }

    /**
     * Two rows: the code row is admin-only (PublishingHistory::ADMIN_ONLY) and
     * keeps every code ever entered, even after a revision overwrites the
     * column; the approval row is the one the customer sees.
     */
    protected function recordCompletion(Publishing $publishing, string $code): void
    {
        $this->history->record($publishing, 'adminEnterPublisherCode', 'Publisher code entered by admin: '.$code);
        $this->history->record($publishing, 'adminApprove', 'Request approved by admin', 'accepted');
    }

    /** Locks the request and its current round; refuses anything but a v2 request under review. */
    protected function lockForReview(Publishing $publishing): array
    {
        $publishing = Publishing::whereKey($publishing->id)->lockForUpdate()->firstOrFail();
        $round = $publishing->currentRound()->lockForUpdate()->first();

        if (! $round || $publishing->status !== 'review' || $round->status !== 'completed') {
            throw ValidationException::withMessages(['status' => [__('Only a request under review can be approved or rejected.')]]);
        }

        return [$publishing, $round];
    }

    /**
     * Proof of agreement, owned by the SHEET rather than by the request.
     *
     * The request may later be deleted at any status; the sheet outlives it and
     * keeps deciding who gets paid, so the roster and the signatures have to
     * outlive it too. The signature files stay owned by their signees (which
     * PublishingDeletionService preserves for the establishing round); this row's
     * roster records signee_id => signature_file_id as the surviving reference.
     */
    protected function recordEstablishment(Publishing $publishing, SigningRound $round, SplitSheet $sheet, User $admin): void
    {
        $signees = $round->signees()->with('signature')->get();

        // The signature file stays owned by the signee; signee_id and
        // signature_file_id are recorded here as the surviving reference. The
        // sheet gets the plain roster().
        $roster = $signees->map(fn (Signee $s) => [
            'signee_id' => (int) $s->id,
            'signature_file_id' => $s->signature?->id,
            'name' => $s->full_name, 'email' => $s->email, 'role' => $s->role, 'share' => (float) $s->share,
            'ktp_num' => $s->ktp_num, 'phone' => $s->phone, 'publisher' => $s->publisher, 'lmk' => $s->lmk,
            // Signee has no date cast, so this is a plain string already.
            'accepted_at' => $s->accepted_at,
            // Null unless STAFF recorded this signature. The evidence has to carry
            // it: the signee row is deleted with the request, and this table is what
            // outlives that.
            'signed_by_user_id' => $s->signed_by_user_id ? (int) $s->signed_by_user_id : null,
            'signed_on_behalf_reason' => $s->signed_on_behalf_reason,
            // Set when staff changed this person's terms after they signed. The
            // signature attached above is genuine; what it was given for is not
            // quite what this row now says.
            'edited_after_signing_at' => $s->edited_after_signing_at,
        ])->all();

        SplitSheetEstablishment::create([
            'split_sheet_id' => $sheet->id,
            'publishing_id' => $publishing->id,
            'signing_round_id' => $round->id,
            // Explicit rather than leaning on the column default: this is the row
            // SignatureResolver looks for, and the one an amendment must never be
            // mistaken for.
            'kind' => 'established',
            'established_by' => $admin->id,
            'established_at' => now(),
            'roster' => $roster,
        ]);
    }

    /** The signed list, in the shape SplitSheetService expects. */
    protected function roster(SigningRound $round): array
    {
        return $round->signees()->get()->map(fn (Signee $s) => [
            'name' => $s->full_name, 'email' => $s->email, 'role' => $s->role, 'share' => (float) $s->share,
            'ktp_num' => $s->ktp_num, 'phone' => $s->phone, 'publisher' => $s->publisher, 'lmk' => $s->lmk,
        ])->all();
    }

    protected function otherSignees(Publishing $publishing): Collection
    {
        $requestorEmail = (string) $publishing->requestor?->user?->email;

        return $publishing->signees->filter(fn ($s) => strcasecmp((string) $s->email, $requestorEmail) !== 0);
    }
}
