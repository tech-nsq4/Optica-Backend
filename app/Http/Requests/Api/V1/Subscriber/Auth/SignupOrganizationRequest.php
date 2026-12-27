<?php

namespace App\Http\Requests\Api\V1\Subscriber\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SignupOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('trade_name') && ! $this->filled('name')) {
            $this->merge([
                'name' => $this->input('trade_name'),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'signup_token' => ['required', 'string', 'size:64'],
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'slug' => [
                'required',
                'string',
                'alpha_dash',
                'min:3',
                'max:30',
                Rule::notIn(['admin', 'www', 'api', 'app']),
                Rule::unique('subscribers', 'slug'),
            ],
            'vat_number' => ['nullable', 'regex:/^3\d{13}3$/'],
            'cr_number' => ['required', 'digits:10'],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->whereNull('deleted_at')],
            'area_id' => [
                'nullable',
                'integer',
                Rule::exists('areas', 'id')
                    ->whereNull('deleted_at')
                    ->where(fn ($query) => $query->where('city_id', $this->input('city_id'))),
            ],
            'branch_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'deals_with_insurance' => ['sometimes', 'boolean'],
            'accept_terms' => ['accepted'],
        ];
    }
}
