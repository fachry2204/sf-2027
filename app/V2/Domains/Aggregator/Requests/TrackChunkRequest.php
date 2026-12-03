<?php

namespace App\V2\Domains\Aggregator\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TrackChunkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The v2 endpoints are JSON APIs consumed by React. A FormRequest failure is
     * thrown before the controller body runs, so the controller's try/catch
     * cannot see it — emit the shared JSON envelope here instead of Laravel's
     * default web redirect / {message, errors} shape.
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new \Illuminate\Http\Exceptions\HttpResponseException(
            \App\V2\Domains\Common\Helpers\ResponseBuilder::validationError(
                new \Illuminate\Validation\ValidationException($validator)
            )
        );
    }

    protected function prepareForValidation(): void
    {

    }

    public function rules(): array
    {
        return [
            'chunk' => 'required|file',
            'index' => 'required|integer',
            'filename' => 'required|string|max:200|regex:/^[A-Za-z0-9._-]+$/',
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => __('The release needs a title.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => __('release title'),
        ];
    }
}
