<?php

namespace App\V2\Domains\Publishing\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Requests\SyncLicenseRequest;
use App\V2\Domains\Publishing\Services\SyncLicenseService;

class SyncLicenseController extends Controller
{
    public function __construct(private readonly SyncLicenseService $service)
    {
    }

    /** A refused switch throws ValidationException; Laravel redirects back with the errors. */
    public function update(string $id, SyncLicenseRequest $request)
    {
        $this->service->switch(Publishing::findOrFail($id), $request->validated('sync_license_type'), current_user());

        return back()->with('success', __('Synchronization licensing type updated.'));
    }
}
