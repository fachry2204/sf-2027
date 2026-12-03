<?php

namespace App\V2\Domains\Common\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The admin status override is a RAW COLUMN WRITE and runs no lifecycle side
 * effects. It is a data-repair tool; the lifecycle buttons (release:
 * review/uploading/verify/reject/accept, publishing: approve/reject) remain the
 * only way to make the system actually do the work.
 *
 * Consequences, accepted and documented in the plan: setting a publishing to
 * 'completed' here leaves split_sheet_id NULL with no established sheet, and a
 * raw 'rejected' records no reason and sets no delete_by. The wizard warns the
 * admin about exactly this next to the control.
 *
 * Jumps are NOT validated against the status machine. draft -> released is
 * allowed. The machine still governs the lifecycle buttons; this tool exists
 * precisely for records whose status is already wrong, and refusing "illegal"
 * moves would block the cases it was built for.
 */
class StatusOverrideService
{
    /** All seven release statuses are settable. */
    public const RELEASE = ['draft', 'pending', 'review', 'uploading', 'released', 'rejected', 'revision'];

    /**
     * Publishing excludes three:
     *  - completed asserts that every songwriter agreed AND acts on it — it is the
     *              state that establishes the split and unlocks contract
     *              generation. A raw write would leave a live licence with no
     *              agreed split and no evidence row. Reachable only through
     *              ReviewService::approve(), which creates both. (Release differs:
     *              a forced `released` is operationally broken — missing UPC,
     *              contract dates, ISRCs — but it asserts distribution, not
     *              consent.)
     *  - expired   owned by the InvalidateExpiredRequest scheduler.
     *  - cancelled the customer's own action; admin has 'rejected', which does
     *              the same thing and carries a reason.
     *
     *  'review' is settable as a repair: a record whose signing round is complete
     *  can be put back under review. (A raw 'review' with no completed round still
     *  dead-ends at approve/reject, which require one.)
     */
    public const PUBLISHING = ['draft', 'pending', 'review', 'rejected'];

    /**
     * @param  array<int, string>  $allowed  one of the constants above
     */
    public function apply(Model $record, string $status, array $allowed, int $actorId): void
    {
        $from = $record->status;

        // Nothing is being set, so nothing to authorise. The edit form always
        // sends a status, so a record already in a non-settable state (completed)
        // must still be correctable — re-sending its own status is a no-op, not
        // an attempt to move it there.
        if ($from === $status) {
            return;
        }

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => [__('That status cannot be set here.')],
            ]);
        }

        // A model observer may hang side effects off this transition — the v2
        // publishing observer creates the recording record here, and may refuse.
        // Status and record commit together or not at all.
        DB::transaction(function () use ($record, $status) {
            $record->forceFill(['status' => $status])->save();
        });

        Log::info('Admin status override applied.', [
            'admin_id' => $actorId,
            'model_type' => $record::class,
            'model_id' => $record->getKey(),
            'from' => $from,
            'to' => $status,
        ]);
    }
}
