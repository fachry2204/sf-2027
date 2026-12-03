<?php

namespace App\V2\Domains\Publishing\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewRejectRequest extends FormRequest
{
    /** The route already requires manage-releases-status. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['reason' => 'required|string|max:2000'];
    }
}
