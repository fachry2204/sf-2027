<?php

namespace App\V2\Domains\Aggregator\Controllers;

use App\Http\Controllers\Controller;
use App\V2\Domains\Aggregator\Models\Release;
use App\V2\Domains\Publishing\Models\SplitSheet;

/**
 * Page routes for the v2 release wizard (/v2/release/*).
 *
 * These only serve the Blade mount for the React app — all data flows through
 * the /v2/session AJAX endpoints. Keeping the page surface here means the old
 * Alpine routes (releases.create/edit) stay untouched as legacy.
 *
 * The aggregator feature gate lives HERE (page level), not on every AJAX call:
 * a customer without the feature never reaches the wizard; ReleaseRequest is
 * profile-based so save/submit works for anyone who got this far.
 */
class ReleasePageController extends Controller
{
    /**
     * GET /v2/releases — the v2 customer listing.
     *
     * Lists every release the customer owns, whichever generation created it,
     * and links all of it to the v2 pages. The v1 listing does the same for the
     * v1 pages. Nothing is filtered by generation: the page you are on decides
     * which form you get, not a marker on the row.
     *
     * Reads through the v1 model for the same reason show() does — the v2
     * aggregator models carry none of the display accessors the listing needs.
     */
    public function index()
    {
        $profileId = current_user()->profile?->id;
        $owned = fn () => \App\Models\Release::where('profileid', $profileId);

        return view('v2.releases.customer.index', [
            'releases' => $owned()->whereNotIn('status', ['draft'])->get(),
            'albums' => $owned()->whereIn('status', ['pending', 'released'])->where('type', 'album')->get(),
            'singles' => $owned()->whereIn('status', ['pending', 'released'])->where('type', 'single')->get(),
            'rejected' => $owned()->where('status', 'rejected')->get(),
            'draft' => $owned()->where('status', 'draft')->get(),
        ]);
    }

    /** GET /v2/release/create — the React wizard, create mode. */
    public function create()
    {
        $this->authorize('access', Release::class);

        return view('customer.releases.wizard');
    }

    /** GET /v2/release/{id}/edit — the React wizard, edit mode. */
    public function edit(string $id)
    {
        $release = Release::query()
            ->ownedBy(current_user()->profile->id)
            ->findOrFail($id);

        $this->authorize('edit', $release);

        return view('customer.releases.wizard', ['release' => $release]);
    }

    /** GET /v2/releases/{id} — the React release detail page. */
    public function show(string $id)
    {
        $release = Release::query()
            ->where('profileid', current_user()->profile?->id)
            ->whereNotIn('status', ['draft'])
            ->findOrFail($id);

        $this->authorize('view', $release);

        // The v2 models are wizard-facing and carry no display accessors (cover_url,
        // genrename, full_url, …); the page reads the same row through the v1 model,
        // which has them. Authorisation stays on the v2 class the policy is bound to.
        $release = \App\Models\Release::with(['tracks', 'histories'])->findOrFail($id);

        // Each track's roster of record. Keyed by sheet id for the view to look up.
        $splitSheets = SplitSheet::with('members')
            ->whereIn('id', $release->tracks->pluck('split_sheet_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        return view('customer.releases.show-v2', compact('release', 'splitSheets'));
    }
}
