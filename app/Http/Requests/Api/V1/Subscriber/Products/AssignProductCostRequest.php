<?php

namespace App\Http\Requests\Api\V1\Subscriber\Products;

use Illuminate\Foundation\Http\FormRequest;

class AssignProductCostRequest extends FormRequest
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
            'unit_cost' => ['required', 'integer', 'min:1', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
