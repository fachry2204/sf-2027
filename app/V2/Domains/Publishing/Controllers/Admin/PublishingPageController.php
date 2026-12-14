<?php

namespace App\V2\Domains\Publishing\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FileService;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Requests\CompleteRequest;
use App\V2\Domains\Publishing\Requests\ReviewRejectRequest;
use App\V2\Domains\Publishing\Requests\SignOnBehalfRequest;
use App\V2\Domains\Publishing\Services\PublishingDeletionService;
use App\V2\Domains\Publishing\Services\PublishingHistoryService;
use App\V2\Domains\Publishing\Services\PublishingService;
use App\V2\Domains\Publishing\Services\ReviewService;
use App\V2\Domains\Publishing\Services\SignatureResolver;
use App\V2\Domains\Publishing\Services\SigningService;
use App\V2\Domains\Publishing\Services\SyncLicenseService;
use Illuminate\Support\Facades\Log;

/** Admin page and decision for a v2 request. A refusal throws ValidationException; Laravel redirects back with it. */
class PublishingPageController extends Controller
{
    public function __construct(
        private readonly ReviewService $review,
        private readonly PublishingService $publishing,
        private readonly PublishingDeletionService $deletion,
    )
    {
    }

    /**
     * GET /v2/admin/publishing — the v2 admin listing.
     *
     * Lists every request, whichever generation created it, and links all of it
     * to the v2 admin pages. Shares the DataTables endpoint with the v1 listing
     * (admin.publishing.get_data); only the links differ.
     */
    public function index()
    {
        return view('v2.publishing.admin.index');
    }

    /** GET /v2/admin/publishing/create */
    public function create()
    {
        return view('admin.publishing.wizard-v2', ['publishing' => new Publishing()]);
    }

    /** GET /v2/admin/publishing/{id}/edit — any status, unlike the customer route. */
    public function edit(string $id)
    {
        return view('admin.publishing.wizard-v2', [
            'publishing' => Publishing::findOrFail($id),
        ]);
    }

    public function show(string $id, SyncLicenseService $sync, SignatureResolver $signatures)
    {
        // No source filter: the v2 admin pages serve any request. Which pages a
        // record opens in is decided by the listing you came from, not by a
        // marker on the row.
        $publishing = Publishing::with(['requestor', 'rounds.signees.signature', 'rounds.signees.signedBy', 'rounds.splitSheet', 'splitSheet.members', 'histories.user'])
            ->findOrFail($id);

        return view('admin.publishing.show-v2', [
            'publishing' => $publishing,
            'syncLocked' => $sync->isLocked((int) $publishing->profileid),
            // Approval re-owns every signature to the establishment record, so the
            // view cannot find them on the signee any more. Resolved here, once.
            'signatures' => $signatures->forRounds($publishing->rounds),
        ]);
    }

    public function destroy(string $id)
    {
        $publishing = Publishing::findOrFail($id);

        $this->deletion->delete($publishing, current_user()->id, 'admin');

        return redirect()->route('v2.admin.publishing.index')->with('success', __('Publishing request deleted.'));
    }

    /** Admin-only: review -> process_upload. No input. */
    public function processUpload(string $id)
    {
        $this->review->processUpload(Publishing::findOrFail($id), current_user());

        return back()->with('success', __('Upload processing started.'));
    }

    /** Admin-only: process_upload -> uploading. No input. */
    public function startUploading(string $id)
    {
        $this->review->startUploading(Publishing::findOrFail($id), current_user());

        return back()->with('success', __('Upload started.'));
    }

    /** Admin-only: uploading -> process_upload. */
    public function backToProcessUpload(string $id)
    {
        $this->review->backToProcessUpload(Publishing::findOrFail($id), current_user());

        return back()->with('success', __('Returned to process upload.'));
    }

    /** Enter the publisher code and complete: what approve used to do. */
    public function complete(string $id, CompleteRequest $request)
    {
        $this->review->complete(Publishing::findOrFail($id), current_user(), $request->validated('publisher_code'));

        return back()->with('success', __('Publishing request approved. The split sheet is now established.'));
    }

    /**
     * Open or reopen a signing round.
     *
     * Reopening closes the live round first, so the old signing links stop
     * working — the confirm dialog says so before this is reached.
     */
    public function startSigning(string $id)
    {
        $record = Publishing::findOrFail($id);

        $this->publishing->startSigning($record, current_user());

        return back()->with('success', __('Signing round opened. Songwriters have been notified.'));
    }

    /**
     * Send a pending songwriter their signing invitation again.
     *
     * A reminder, not a new invitation: the token is the credential and it does
     * not rotate, so the link in the second mail is the one already in the
     * first. Staff needed this the moment a mail bounced or was filed as spam —
     * until now only the v1 admin page and the customer's own page offered it,
     * so chasing a signature from the v2 page meant asking the customer to.
     */
    public function resend(string $id)
    {
        // whereNotNull: a signee with no round has no invitation to repeat.
        // resend() would refuse it anyway, and a 404 says why more honestly than
        // a redirect carrying "cannot send notification".
        $signee = Signee::whereKey($id)->whereNotNull('signing_round_id')->firstOrFail();
        $admin = current_user();

        try {
            $this->publishing->resend($signee);
        } catch (\Throwable $th) {
            Log::error('Failed to send a signing invitation again.', [
                'signee_id' => $signee->id,
                'round_id' => $signee->signing_round_id,
                'admin_id' => $admin->id,
                'message' => $th->getMessage(),
            ]);

            return back()->withErrors(error_message($th));
        }

        // Ids only. The songwriter's name and email are personal data and the
        // application log has no retention boundary; signOnBehalf logs the same
        // way, for the same reason.
        Log::info('Signing invitation sent again by admin.', [
            'signee_id' => $signee->id,
            'round_id' => $signee->signing_round_id,
            'publishing_id' => $signee->publishingid,
            'admin_id' => $admin->id,
        ]);

        return back()->with('success', __('Invitation sent again.'));
    }

    public function reject(string $id, ReviewRejectRequest $request)
    {
        $this->review->reject(Publishing::findOrFail($id), current_user(), $request->validated('reason'));

        return back()->with('success', __('Publishing request rejected.'));
    }

    /**
     * Record a songwriter's signature on their behalf, attributed to the staff
     * member doing it.
     *
     * This replaces staff opening the guest token link, which carried no admin
     * scope and therefore produced a row indistinguishable from the songwriter's
     * own act. The signature image is optional — written consent held offline is
     * a legitimate record, and the reason carries it.
     */
    public function signOnBehalf(
        string $id,
        SignOnBehalfRequest $request,
        SigningService $signing,
        PublishingHistoryService $history,
    ) {
        $signee = Signee::whereKey($id)->whereNotNull('signing_round_id')->firstOrFail();
        $admin = current_user();
        $reason = (string) $request->validated('reason');

        try {
            // Acceptance first, image second. The other way round leaves a
            // signature file attached to a signee who never accepted when
            // approve() refuses — a closed round, someone who signed in the
            // meantime — and a retry then adds a second orphan. The image is
            // optional anyway; the reason is the record.
            $signing->approve($signee, true, $admin, $reason);

            $history->record(
                $signee->publishing,
                'adminSignOnBehalf',
                sprintf(
                    "Signature recorded on behalf of %s (%s) by admin.\nReason: %s",
                    $signee->full_name,
                    $signee->email,
                    $reason,
                ),
            );

            // Ids only. The songwriter's name, email and the reason text are all
            // personal data; the history row already holds them under the retention
            // boundary that table declares, and the application log has no such
            // boundary. SignController logs the guest path the same way.
            Log::info('Staff recorded a signature on behalf of a songwriter.', [
                'signee_id' => $signee->id,
                'round_id' => $signee->signing_round_id,
                'publishing_id' => $signee->publishingid,
                'admin_id' => $admin->id,
                'signature_attached' => $request->hasFile('signature'),
            ]);
        } catch (\Throwable $th) {
            Log::error('Staff failed to record a signature on behalf of a songwriter.', [
                'signee_id' => $signee->id,
                'admin_id' => $admin->id,
                'message' => $th->getMessage(),
            ]);

            return back()->withErrors(error_message($th));
        }

        // Outside the block above, and deliberately not fatal: the acceptance is
        // already recorded and is valid without an image. Failing the whole
        // request here would report an error for something that succeeded.
        if ($file = $request->file('signature')) {
            try {
                FileService::store($file, $signee, $signee->publishing->requestor, 'signature', 'files');
            } catch (\Throwable $th) {
                Log::error('Signature recorded but its file could not be stored.', [
                    'signee_id' => $signee->id,
                    'admin_id' => $admin->id,
                    'message' => $th->getMessage(),
                ]);

                return back()->with(
                    'success',
                    __('Signature recorded on behalf of :name, but the file could not be attached. Try uploading it again.', ['name' => $signee->full_name]),
                );
            }
        }

        return back()->with('success', __('Signature recorded on behalf of :name.', ['name' => $signee->full_name]));
    }
}
