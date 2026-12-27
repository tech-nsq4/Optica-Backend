<?php

namespace App\Http\Requests\Api\V1\Admin\Billing;

use App\Enums\Admin\CouponDiscountType;
use App\Enums\Admin\CouponDuration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCouponRequest extends FormRequest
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
            'code' => ['required', 'string', 'min:3', 'max:40', 'alpha_dash', 'unique:coupons,code'],
            'discount_type' => ['nullable', Rule::enum(CouponDiscountType::class)],
            'discount_value' => ['required', 'integer', 'min:1'],
            'duration' => ['required', Rule::enum(CouponDuration::class)],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }
    }
}
