<?php

namespace App\Http\Requests\Api\V1\Subscriber\Auth;

use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\In;

class LoginSubscriberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string|In>>
     */
    public function rules(): array
    {
        return [
            'login' => ['required_without:phone', 'nullable', 'string', 'max:255'],
            'phone' => ['required_without:login', 'nullable', 'string', 'regex:/^5\d{8}$/'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
            'slug' => ['sometimes', 'nullable', 'string', 'alpha_dash', 'min:3', 'max:30'],
        ];
    }

    /**
     * The phone, email, or username the user typed, plus the field errors should be reported on.
     *
     * @return array{identifier: string, field: string}
     */
    public function identifier(): array
    {
        if (filled($this->validated('login'))) {
            return ['identifier' => trim((string) $this->validated('login')), 'field' => 'login'];
        }

        return ['identifier' => (string) $this->validated('phone'), 'field' => 'phone'];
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
