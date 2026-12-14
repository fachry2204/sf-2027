<?php

namespace App\V2\Domains\Publishing\Controllers;

use App\Http\Controllers\Controller;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Models\PublishingHistory;
use App\V2\Domains\Publishing\Models\Signee;
use App\V2\Domains\Publishing\Services\PublishingDeletionService;
use App\V2\Domains\Publishing\Services\PublishingService;
use App\V2\Domains\Publishing\Services\SignatureResolver;

/** Blade pages for v2 publishing. Data for the wizard flows through /v2/session. */
class PublishingPageController extends Controller
{
    public function __construct(
        private readonly PublishingService $service,
        private readonly PublishingDeletionService $deletion,
    ) {
    }

    /**
     * GET /v2/publishing — the v2 customer listing.
     *
     * Lists every request the customer owns, whichever generation created it,
     * and links all of it to the v2 pages. The v1 listing does the same for the
     * v1 pages. Nothing is filtered by generation: the page you are on decides
     * which form you get, not a marker on the row.
     */
    public function index()
    {
        return view('v2.publishing.customer.index', [
            'publishings' => current_user()->profile->publishings,
        ]);
    }

    public function create()
    {
        abort_unless(current_user()->profile?->canRequestPublishing(), 403);

        return view('customer.publishing.wizard', ['publishing' => new Publishing()]);
    }

    public function edit(string $id)
    {
        abort_unless(current_user()->profile?->feature_publishing, 403);

        return view('customer.publishing.wizard', ['publishing' => $this->owned($id, PublishingService::EDITABLE)]);
    }

    public function show(string $id, SignatureResolver $signatures)
    {
        $publishing = $this->owned($id);
        abort_if($publishing->status === 'draft', 404);
        $publishing->load(['rounds.rejector', 'rounds.signees.signature', 'rounds.signees.signedBy', 'splitSheet.members', 'signees', 'requestor',
            // Admin-only review steps (and the publisher code) stay off the customer's timeline.
            'histories' => fn ($q) => $q->whereNotIn('action', PublishingHistory::ADMIN_ONLY),
            'histories.user',
        ]);

        return view('customer.publishing.show-v2', [
            'publishing' => $publishing,
            // Approval re-owns every signature to the establishment record, so the
            // view cannot find them on the signee any more. Resolved here, once.
            'signatures' => $signatures->forRounds($publishing->rounds),
        ]);
    }

    public function cancel(string $id)
    {
        // Resolved outside the try: a wrong id or another owner's request must
        // 404, not get swallowed into a redirect back with an error.
        $publishing = $this->owned($id);

        try {
            $this->service->cancel($publishing);
        } catch (\Throwable $th) {
            return back()->withErrors(error_message($th));
        }

        return redirect()->route('v2.publishing.show', $id)->with('success', __('Publishing request cancelled.'));
    }

    public function destroy(string $id)
    {
        // Resolved outside the try, like cancel(): a wrong id, another owner's
        // request, or a status outside draft|rejected must 404, not get swallowed
        // into a redirect back with an error.
        $publishing = $this->owned($id, ['draft', 'rejected']);

        try {
            $this->deletion->delete($publishing, current_user()->id, 'customer');
        } catch (\Throwable $th) {
            return back()->withErrors(error_message($th));
        }

        return redirect()->route('v2.publishing.index')->with('success', __('Publishing request deleted.'));
    }

    public function resend(string $id)
    {
        $signee = Signee::whereKey($id)
            ->whereHas('publishing', fn ($q) => $q->where('profileid', current_user()->profile->id))
            ->firstOrFail();

        try {
            $this->service->resend($signee);
        } catch (\Throwable $th) {
            return back()->withErrors(error_message($th));
        }

        return back()->with('success', __('Invitation sent again.'));
    }

    protected function owned(string $id, ?array $statuses = null): Publishing
    {
        return Publishing::where('profileid', current_user()->profile?->id)
            ->when($statuses, fn ($q) => $q->whereIn('status', $statuses))
            ->findOrFail($id);
    }
}
