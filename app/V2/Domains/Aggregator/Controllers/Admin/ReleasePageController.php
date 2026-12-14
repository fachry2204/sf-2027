<?php

namespace App\V2\Domains\Aggregator\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\V2\Domains\Aggregator\Exceptions\InvalidReleaseStatusTransitionException;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Aggregator\Models\Track;
use App\V2\Domains\Aggregator\Requests\RejectReleaseRequest;
use App\V2\Domains\Aggregator\Requests\ReviewReleaseRequest;
use App\V2\Domains\Aggregator\Requests\VerifyReleaseRequest;
use App\V2\Domains\Aggregator\Services\ReleaseService;
use App\V2\Domains\Publishing\Models\SplitSheet;

/**
 * Blade pages for the admin v2 release surface. Data for the wizard flows
 * through /v2/session/admin/releases.
 *
 * Privilege is on the route; these methods do not re-check it.
 */
class ReleasePageController extends Controller
{
    public function __construct(private readonly ReleaseService $service)
    {
    }

    /**
     * GET /v2/admin/releases — the v2 admin listing.
     *
     * Lists every release, whichever generation created it, and links all of it
     * to the v2 admin pages. The v1 admin listing does the same for the v1
     * pages. Rows are fetched by the same DataTables endpoint both listings
     * already share (admin.releases.get_data); only the links differ.
     */
    public function index()
    {
        // Limited viewers (e.g. Partner) only ever count what they may see: published releases.
        $limited = !auth()->user()->can('view-releases-all');

        // The cards say "released", so drafts and unfinished releases are not counted in them.
        $by_type = Release::where('status', 'released')->selectRaw('type, COUNT(*) as count')->groupBy('type')->pluck('count', 'type');
        $by_type['tracks'] = $limited
            ? Track::whereHas('releases', fn ($query) => $query->where('status', 'released'))->count()
            : Track::count();

        $by_status = Release::when($limited, fn ($query) => $query->where('status', 'released'))
            ->selectRaw('status, COUNT(*) as count')->groupBy('status')->pluck('count', 'status');
        // "All Releases" lists everything except drafts, which have their own tab.
        $by_status['all'] = $by_status->except('draft')->sum();

        return view('v2.releases.admin.index', compact('by_status', 'by_type'));
    }

    /** GET /v2/admin/releases/create */
    public function create()
    {
        return view('admin.aggregator.wizard-v2');
    }

    /** GET /v2/admin/releases/{id}/edit — any status, unlike the customer route. */
    public function edit(string $id)
    {
        return view('admin.aggregator.wizard-v2', ['release' => Release::findOrFail($id)]);
    }

    /** GET /v2/admin/releases/{id} — read-only detail. */
    public function show(string $id)
    {
        // Authorised against the v2 model the policy is bound to, then re-read
        // through v1 for the display accessors (cover_url, genrename, …) that
        // the v2 aggregator models do not define. Same approach as the customer
        // page; see ReleasePageController in the parent namespace.
        $this->authorize('view', Release::findOrFail($id));

        $release = \App\Models\Release::with(['tracks', 'histories', 'profile'])->findOrFail($id);

        $splitSheets = SplitSheet::with('members')
            ->whereIn('id', $release->tracks->pluck('split_sheet_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        return view('admin.aggregator.show-v2', compact('release', 'splitSheets'));
    }

    /** PUT /v2/admin/releases/{id}/review — pending/revision → review. */
    public function review(ReviewReleaseRequest $request, string $id)
    {
        $release = Release::findOrFail($id);
        $this->authorize('review', $release);

        try {
            $this->service->adminReview($release, $request->validated('aggregator'));
        } catch (InvalidReleaseStatusTransitionException $e) {
            return back()->withErrors(['error' => error_message($e)]);
        }

        return back()->with('success', __('Release moved to review.'));
    }

    /** PUT /v2/admin/releases/{id}/uploading — review → uploading. */
    public function uploading(string $id)
    {
        $release = Release::findOrFail($id);
        $this->authorize('upload', $release);

        try {
            $this->service->adminUpload($release);
        } catch (InvalidReleaseStatusTransitionException $e) {
            return back()->withErrors(['error' => error_message($e)]);
        }

        return back()->with('success', __('Release moved to uploading.'));
    }

    /** PUT /v2/admin/releases/{id}/verify — uploading → released. */
    public function verify(VerifyReleaseRequest $request, string $id)
    {
        $release = Release::findOrFail($id);
        $this->authorize('verify', $release);

        try {
            $this->service->adminApprove($release, $request->validated());
        } catch (InvalidReleaseStatusTransitionException $e) {
            return back()->withErrors(['error' => error_message($e)]);
        }

        return back()->with('success', __('Release published.'));
    }

    /** PUT /v2/admin/releases/{id}/reject — pending/review/uploading → rejected. */
    public function reject(RejectReleaseRequest $request, string $id)
    {
        $release = Release::findOrFail($id);
        $this->authorize('reject', $release);

        try {
            $this->service->adminReject($release, $request->validated('reason'));
        } catch (InvalidReleaseStatusTransitionException $e) {
            return back()->withErrors(['error' => error_message($e)]);
        }

        return back()->with('success', __('Release rejected.'));
    }

    /** PUT /v2/admin/releases/{id}/accept — revision → previous status. */
    public function accept(string $id)
    {
        $release = Release::findOrFail($id);
        $this->authorize('accept', $release);

        try {
            $this->service->adminAcceptRevision($release);
        } catch (InvalidReleaseStatusTransitionException $e) {
            return back()->withErrors(['error' => error_message($e)]);
        }

        return back()->with('success', __('Revision accepted.'));
    }
}
