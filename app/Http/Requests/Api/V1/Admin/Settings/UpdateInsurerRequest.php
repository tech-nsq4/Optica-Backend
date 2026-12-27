<?php

namespace App\Http\Requests\Api\V1\Admin\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInsurerRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'nphies_payer_id' => [
                'sometimes',
                'required',
                'string',
                'max:40',
                'alpha_dash',
                Rule::unique('insurers', 'nphies_payer_id')->ignore($this->route('insurer')),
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
