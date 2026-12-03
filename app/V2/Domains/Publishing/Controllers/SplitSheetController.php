<?php

namespace App\V2\Domains\Publishing\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\V2\Domains\Common\Services\AdminScope;
use App\V2\Domains\Common\Traits\HandlesJsonResponses;
use App\V2\Domains\Publishing\Models\SplitSheet;
use App\V2\Domains\Publishing\Requests\AmendRecipientsRequest;
use App\V2\Domains\Publishing\Requests\AmendSplitSheetRequest;
use App\V2\Domains\Publishing\Services\SplitSheetService;
use App\V2\Domains\Publishing\Services\SubjectResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use RuntimeException;
use Illuminate\Validation\ValidationException;

class SplitSheetController extends Controller
{
    use HandlesJsonResponses;

    public function __construct(
        private readonly SplitSheetService $service,
        private readonly AdminScope $scope,
    ) {
    }

    /**
     * Staff building a request on a customer's behalf get THAT customer's view —
     * the same list, judged by the same rule.
     *
     * Before this, the admin list was narrower than the customer's own: it had no
     * membership branch, so a co-writer's request built on another writer's sheet
     * was invisible to staff and could not even be saved.
     */
    public function get_split_sheet(Request $request, SubjectResolver $subjects)
    {
        $validated = $request->validate(['profileid' => 'nullable|integer']);

        // Admin-only profile scope — a customer's profileid param is ignored.
        $isAdmin = $this->scope->allows('create-publishing', 'edit-publishing');
        $profileId = $isAdmin && isset($validated['profileid'])
            ? (int) $validated['profileid']
            : (int) current_user()->profile?->id;

        try {
            $subject = $subjects->forProfile($profileId);
        } catch (ModelNotFoundException $e) {
            // FIRST: ModelNotFoundException extends RuntimeException, so catching
            // the general case above this one would swallow it and leave this
            // block dead.
            return response()->json([
                'success' => false,
                'message' => __('That customer no longer exists.'),
                'errors' => ['profileid' => [__('That customer no longer exists.')]],
            ], 422);
        } catch (RuntimeException $e) {
            // A profile with no user account. user_profiles.userid is NOT NULL, so
            // this is unreachable today — kept because the resolver is right to
            // refuse rather than fall back to the staff member, and because one
            // bad row must not blank the picker for the whole form.
            return response()->json([
                'success' => false,
                'message' => __('This customer has no user account, so their split sheets cannot be listed.'),
                'errors' => ['profileid' => [__('This customer has no user account.')]],
            ], 422);
        }

        return response()->json([
            "success" => true,
            "data" => $this->service->listForUser($subject),
        ]);
    }

    /**
     * Requests this sheet decides the split for, and whether it can be amended
     * right now.
     *
     * Admin only (route middleware). Read before an amendment is saved, because a
     * sheet is shared and a one-request correction can reprice several — and
     * because a sheet in a signing round cannot be amended at all.
     */
    public function usage(Request $request, string $id)
    {
        // exists, not just integer: isReachableBy() resolves the profile, and an
        // unknown id would surface as a not-found thrown from inside the
        // reachability check rather than as the bad input it is.
        $validated = $request->validate(['profileid' => 'required|integer|exists:user_profiles,id']);

        $sheet = SplitSheet::findOrFail($id);

        // The same reachability rule amend() applies, not a stricter one: a
        // screen that refuses to describe a sheet staff are allowed to change is
        // the read/write split this domain keeps getting wrong. An unreachable
        // sheet is still refused, so this is not an enumeration surface.
        abort_unless($this->service->isReachableBy($sheet, (int) $validated['profileid']), 403);

        $requests = $this->service->usage($sheet);

        return response()->json([
            'success' => true,
            'data' => [
                'count' => count($requests),
                'state' => $sheet->state,
                'locked' => (bool) $sheet->lock_reason,
                // Amending reaches this owner's other requests; the panel pairs
                // the name with the usage list before the save.
                'profileid' => (int) $sheet->profileid,
                'ownerName' => $sheet->profile?->full_name,
                'requests' => $requests,
            ],
        ]);
    }

    /** Staff amendment of the roster. Admin only (route middleware). */
    public function amend(string $id, AmendSplitSheetRequest $request)
    {
        try {
            $sheet = SplitSheet::findOrFail($id);

            $result = $this->service->amend(
                $sheet,
                (int) $request->validated('profileid'),
                $request->validated('members'),
                (string) $request->validated('reason'),
                current_user(),
            );

            $recipients = $result['recipients'];

            return $this->jsonSuccess([
                'establishmentId' => $result['establishment']?->id,
                'affectedRequests' => count($this->service->usage($sheet)),
                // Flat merge, like the keys above it: jsonSuccess() does not nest.
                'notified' => [
                    'songwriters' => $recipients->songwriters,
                    'owners' => $recipients->owners,
                    'skipped' => $recipients->skipped,
                    'invited' => $recipients->invited,
                ],
            ]);
        } catch (ValidationException $e) {
            // Wrong customer, or a sheet held by an open round.
            return $this->jsonValidationError($e, 'split_sheet');
        } catch (ModelNotFoundException $e) {
            abort(404);
        } catch (\Throwable $th) {
            return $this->jsonError($th, 'Failed to amend the split sheet.');
        }
    }

    /**
     * Who an amendment would reach. Read-only; nothing is saved.
     *
     * POST because it carries the draft roster in the body. Admin only (route
     * middleware), and the same reachability check as usage() and amend(): one
     * rule for who may act on a sheet, so the preview can never refuse what the
     * save would accept.
     *
     * Counts only, never addresses. The admin can already see every email in
     * the form they are editing, so a list adds nothing — and an endpoint that
     * echoes resolved accounts back is a worse thing to own than one that
     * counts them.
     */
    public function recipients(string $id, AmendRecipientsRequest $request)
    {
        $sheet = SplitSheet::findOrFail($id);

        abort_unless($this->service->isReachableBy($sheet, (int) $request->validated('profileid')), 403);

        // No try/catch: previewRecipients() reads and throws nothing.
        ['recipients' => $set, 'state' => $state] = $this->service->previewRecipients(
            $sheet,
            $request->validated('members'),
            $request->validated('reason'),
        );

        return $this->jsonSuccess([
            'songwriters' => $set->songwriters,
            'owners' => $set->owners,
            'skipped' => $set->skipped,
            // Why an empty set is empty. Without it the panel cannot tell "this
            // sheet was never agreed" from "you changed nothing" from a zero
            // that is simply wrong.
            'state' => $state,
        ]);
    }
}
