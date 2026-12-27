<?php

namespace App\Http\Requests\Api\V1\Admin\Plans;

use App\Enums\Shared\PlanPricing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'name_ar' => ['required', 'string', 'min:2', 'max:100'],
            'slug' => ['nullable', 'alpha_dash', 'min:2', 'max:50', 'unique:plans,slug'],
            'price' => ['required', 'integer', 'min:0'],
            'pricing' => ['required', Rule::enum(PlanPricing::class)],
            'branch_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'user_limit' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'sms_quota' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'features' => ['nullable', 'array'],
            'features.*' => ['boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
