<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UploadReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('admin');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'report'    => 'required|file|mimes:xlsx',
            'sheet'     => 'nullable|string|max:100',
            'source'    => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Support\Aggregators::all()))],
            'month'     => 'required|integer|between:1,12',
            'year'      => 'required|integer|between:2000,2100',
            'existing'  => 'nullable|in:append,replace',
            'currency'  => 'required|in:IDR,USD,EUR',
        ];
    }
}
