<?php

namespace App\Http\Requests\Api\V1\Subscriber\Insurance;

use Illuminate\Foundation\Http\FormRequest;

class IndexPreauthorizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'prescription_id' => ['required_without:customer_id', 'nullable', 'integer'],
            'customer_id' => ['required_without:prescription_id', 'nullable', 'integer'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'usable' => ['sometimes', 'boolean'],
        ];
    }
}
