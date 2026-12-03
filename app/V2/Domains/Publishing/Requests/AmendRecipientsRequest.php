<?php

namespace App\V2\Domains\Publishing\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The dry run behind the amend confirmation step.
 *
 * Same member rules as the save (shared, not copied), but `reason` is optional:
 * the preview is shown before the admin has necessarily finished writing it,
 * and refusing to say who will be emailed until the reason is long enough would
 * make the confirmation useless at the moment it is needed.
 *
 * Privilege is the can:edit-publishing middleware on the route.
 */
class AmendRecipientsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'profileid' => ['required', 'integer', 'exists:user_profiles,id'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ] + AmendSplitSheetRequest::memberRules();
    }
}
