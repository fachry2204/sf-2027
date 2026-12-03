<?php

namespace App\V2\Domains\Common\Controllers;

use App\Http\Controllers\Controller;
use App\V2\Domains\Common\Services\ProfileOptionService;
use App\V2\Domains\Common\Traits\HandlesJsonResponses;
use Illuminate\Http\Request;

/**
 * Source for the admin "assign to user" picker.
 *
 * The form bootstrap carries a first page; this serves the rest as the user
 * types, so a large customer table never ships whole on every wizard load.
 */
class ProfileOptionController extends Controller
{
    use HandlesJsonResponses;

    public function __construct(private readonly ProfileOptionService $profiles)
    {
    }

    public function search(Request $request)
    {
        // Either assignment permission opens this; the route already requires
        // staff. Capped at 100 chars so % and _ cannot force an unbounded scan.
        abort_unless(
            current_user()->hasPermission('create-releases')
            || current_user()->hasPermission('edit-releases')
            || current_user()->hasPermission('create-publishing')
            || current_user()->hasPermission('edit-publishing'),
            403,
        );

        $validated = $request->validate(['q' => 'nullable|string|max:100']);

        return $this->jsonSuccess(['data' => $this->profiles->search($validated['q'] ?? null)]);
    }
}
