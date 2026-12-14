<?php

namespace App\V2\Domains\Aggregator\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'aggregator' => ['required', \Illuminate\Validation\Rule::in(array_values(\App\Support\Aggregators::all()))],
        ];
    }
}
