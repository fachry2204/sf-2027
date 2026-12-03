<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route already gated by can:manage-roles
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['exists:access_permissions,id'],
            'notifications' => ['nullable', 'array'],
            'notifications.*' => [Rule::in(array_keys(config('admin-notifications.categories')))],
        ];
    }
}
