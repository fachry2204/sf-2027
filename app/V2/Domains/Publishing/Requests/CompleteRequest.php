<?php

namespace App\V2\Domains\Publishing\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CompleteRequest extends FormRequest
{
    /** The route already requires manage-publishing-status. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['publisher_code' => ['required', 'string', 'max:255']];
    }

    public function messages(): array
    {
        return ['publisher_code.required' => __('Enter the publisher code.')];
    }
}
