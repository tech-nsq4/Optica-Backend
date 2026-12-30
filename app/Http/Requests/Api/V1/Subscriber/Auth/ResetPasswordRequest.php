<?php

namespace App\Http\Requests\Api\V1\Subscriber\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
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
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->numbers()],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('reset_token') && ! $this->filled('token')) {
            $this->merge([
                'token' => $this->input('reset_token'),
            ]);
        }
    }
}
