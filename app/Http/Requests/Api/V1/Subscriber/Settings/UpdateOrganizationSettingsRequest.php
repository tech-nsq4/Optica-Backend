<?php

namespace App\Http\Requests\Api\V1\Subscriber\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrganizationSettingsRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'vat_number' => ['required', 'regex:/^3\d{13}3$/'],
            'cr_number' => ['required', 'digits:10'],
            'activity' => ['nullable', 'string', 'max:255'],
            'moh_license' => ['nullable', 'string', 'max:50'],
            'confirm_vat_change' => ['sometimes', 'boolean'],
        ];
    }
}
