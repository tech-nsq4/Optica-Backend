<?php

namespace App\Http\Requests\Api\V1\Subscriber\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSalesSettingsRequest extends FormRequest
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
            'prices_include_vat' => ['sometimes', 'boolean'],
            'max_cashier_discount_pct' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'default_deposit_pct' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'frame_return_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'exam_reminder_days' => ['sometimes', 'integer', 'min:1', 'max:1095'],
            'auto_print_receipt' => ['sometimes', 'boolean'],
            'auto_print_lab_card' => ['sometimes', 'boolean'],
        ];
    }
}
