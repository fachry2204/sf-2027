<?php

namespace App\V2\Domains\Aggregator\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => 'required|string',
        ];
    }
}
