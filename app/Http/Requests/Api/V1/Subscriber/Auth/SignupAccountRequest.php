<?php

namespace App\Http\Requests\Api\V1\Subscriber\Auth;

use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class SignupAccountRequest extends FormRequest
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
        if ($this->filled('challenge_token')) {
            return [
                'challenge_token' => ['required', 'string', 'size:64'],
                'code' => ['required', 'string', 'size:6'],
            ];
        }

        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^5\d{8}$/'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->numbers()],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('phone') && ! $this->filled('challenge_token')) {
            $this->merge([
                'phone' => PhoneNormalizer::saudiMobile((string) $this->input('phone')),
            ]);
        }
    }
}
