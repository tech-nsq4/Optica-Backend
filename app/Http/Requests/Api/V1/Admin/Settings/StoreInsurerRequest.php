<?php

namespace App\Http\Requests\Api\V1\Admin\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInsurerRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'nphies_payer_id' => [
                'required',
                'string',
                'max:40',
                'alpha_dash',
                Rule::unique('insurers', 'nphies_payer_id'),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nphies_payer_id')) {
            $this->merge([
                'nphies_payer_id' => strtoupper(trim((string) $this->input('nphies_payer_id'))),
            ]);
        }
    }
}
