<?php

namespace App\Http\Requests\Api\V1\Admin\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGeneralSettingsRequest extends FormRequest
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
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'vat_effective_from' => ['required', 'date'],
            'seller_name' => ['required', 'string', 'max:255'],
            'seller_vat_number' => ['required', 'string', 'regex:/^3\d{13}3$/'],
            'require_owner_2fa' => ['sometimes', 'boolean'],
            'require_staff_2fa' => ['sometimes', 'boolean'],
            'password_min_length' => ['required', 'integer', 'min:6', 'max:128'],
            'lockout_attempts' => ['required', 'integer', 'min:1', 'max:50'],
        ];
    }
}
