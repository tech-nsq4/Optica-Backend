<?php

namespace App\Http\Requests\Api\V1\Subscriber\Branches;

use Illuminate\Foundation\Http\FormRequest;

class StoreBranchRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'building_no' => ['required', 'digits:4'],
            'street' => ['required', 'string', 'max:127'],
            'district' => ['required', 'string', 'max:127'],
            'city' => ['required', 'string', 'max:127'],
            'postal_code' => ['required', 'digits:5'],
            'additional_no' => ['nullable', 'digits:4'],
            'opening_hours' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
