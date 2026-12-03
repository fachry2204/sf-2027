<?php

namespace App\V2\Domains\Aggregator\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'upc' => 'required|string|max:15',
            'isrc' => 'required|array|min:1',
            'isrc.*' => 'required|string|max:15',
        ];
    }
}
