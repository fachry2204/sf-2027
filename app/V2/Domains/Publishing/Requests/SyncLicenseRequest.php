<?php

namespace App\V2\Domains\Publishing\Requests;

use App\V2\Domains\Publishing\Services\SyncLicenseService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncLicenseRequest extends FormRequest
{
    /** The route group already requires manage-releases-status. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['sync_license_type' => ['required', Rule::in(SyncLicenseService::TYPES)]];
    }
}
