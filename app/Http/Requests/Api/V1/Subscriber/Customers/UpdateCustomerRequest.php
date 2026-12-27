<?php

namespace App\Http\Requests\Api\V1\Subscriber\Customers;

use App\Enums\Subscriber\CustomerGender;
use App\Enums\Subscriber\PreferredChannel;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'min:3', 'max:120'],
            'phone' => ['sometimes', 'required', 'string', 'regex:/^5\d{8}$/'],
            'national_id' => ['sometimes', 'nullable', 'string', 'regex:/^[12]\d{9}$/'],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before:today'],
            'gender' => ['sometimes', 'nullable', Rule::enum(CustomerGender::class)],
            'preferred_channel' => ['sometimes', Rule::enum(PreferredChannel::class)],
            'insurer_id' => ['sometimes', 'nullable', 'integer', Rule::exists('insurers', 'id')->where(fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))],
            'policy_no' => ['required_with:insurer_id', 'nullable', 'string', 'max:40'],
            'member_no' => ['sometimes', 'nullable', 'string', 'max:40'],
            'class' => ['sometimes', 'nullable', 'string', 'max:40'],
            'optical_cap' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'expires_at' => ['required_with:insurer_id', 'nullable', 'date'],
            'is_business' => ['sometimes', 'boolean'],
            'vat_number' => ['required_if:is_business,true', 'nullable', 'string', 'regex:/^3\d{13}3$/'],
            'cr_number' => ['sometimes', 'nullable', 'digits:10'],
            'address' => ['sometimes', 'nullable', 'array'],
            'address.building_no' => ['nullable', 'string', 'max:20'],
            'address.street' => ['nullable', 'string', 'max:120'],
            'address.district' => ['nullable', 'string', 'max:120'],
            'address.city' => ['nullable', 'string', 'max:120'],
            'address.postal_code' => ['nullable', 'string', 'max:10'],
            'marketing_consent' => ['sometimes', 'boolean'],
            'health_data_consent' => ['sometimes', 'accepted'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge([
                'phone' => PhoneNormalizer::saudiMobile((string) $this->input('phone')),
            ]);
        }

        if ($this->has('health_data_consent')) {
            $this->merge([
                'health_data_consent' => filter_var($this->input('health_data_consent'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            ]);
        }
    }
}
