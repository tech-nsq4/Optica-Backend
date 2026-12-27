<?php

namespace App\Http\Requests\Api\V1\Subscriber\Roles;

use Illuminate\Foundation\Http\FormRequest;

class StoreRoleRequest extends FormRequest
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
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'copy_from' => ['sometimes', 'nullable', 'string', 'max:40'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string'],
            'limits' => ['sometimes', 'array'],
            'limits.max_discount_pct' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'limits.max_return_amount' => ['sometimes', 'integer', 'min:0'],
            'limits.invoice_days' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
