<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SendBackForRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is gated by can:manage-user-status.
        return true;
    }

    public function rules(): array
    {
        return [
            'items'   => 'required|array|min:1',
            'items.*' => 'required|string|in:' . implode(',', array_keys(config('profile-revision.items'))),
            'reason'  => 'nullable|string|max:255',
        ];
    }
}