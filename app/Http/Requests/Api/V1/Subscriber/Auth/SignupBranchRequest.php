<?php

namespace App\Http\Requests\Api\V1\Subscriber\Auth;

use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;

class SignupBranchRequest extends FormRequest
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
            'signup_token' => ['required', 'string', 'size:64'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'regex:/^5\d{8}$/'],
            'city' => ['nullable', 'string', 'max:100'],
            'building_no' => ['nullable', 'string', 'max:20'],
            'street' => ['nullable', 'string', 'max:150'],
            'district' => ['nullable', 'string', 'max:150'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'additional_no' => ['nullable', 'string', 'max:20'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge([
                'phone' => PhoneNormalizer::saudiMobile((string) $this->input('phone')),
            ]);
        }
    }
}
