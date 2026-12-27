<?php

namespace App\Http\Requests\Api\V1\Admin\Plans;

use App\Enums\Shared\PlanPricing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlanRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'name_ar' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'slug' => [
                'sometimes',
                'required',
                'alpha_dash',
                'min:2',
                'max:50',
                Rule::unique('plans', 'slug')->ignore($this->route('plan')),
            ],
            'price' => ['sometimes', 'required', 'integer', 'min:0'],
            'pricing' => ['sometimes', 'required', Rule::enum(PlanPricing::class)],
            'branch_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'user_limit' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'sms_quota' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'features' => ['sometimes', 'array'],
            'features.*' => ['boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
