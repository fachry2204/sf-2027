<?php

namespace App\V2\Domains\Publishing\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only. Privilege is can:sign-publishing-on-behalf on the route.
 *
 * The signature file is optional: staff may hold written consent with no image
 * to attach. The reason is not — it is the record in that case.
 */
class SignOnBehalfRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'signature' => ['nullable', 'file', 'mimes:jpeg,png,jpg,pdf', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => __('Say why this signature is being recorded on the songwriter\'s behalf.'),
            'reason.min' => __('Give enough detail to stand as the record of consent.'),
        ];
    }
}
