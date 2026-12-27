<?php

namespace App\Http\Requests\Api\V1\Subscriber\Branches;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBranchRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'building_no' => ['sometimes', 'required', 'digits:4'],
            'street' => ['sometimes', 'required', 'string', 'max:127'],
            'district' => ['sometimes', 'required', 'string', 'max:127'],
            'city' => ['sometimes', 'required', 'string', 'max:127'],
            'postal_code' => ['sometimes', 'required', 'digits:5'],
            'additional_no' => ['sometimes', 'nullable', 'digits:4'],
            'opening_hours' => ['sometimes', 'nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
