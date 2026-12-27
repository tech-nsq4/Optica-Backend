<?php

namespace App\Http\Requests\Api\V1\Subscriber\Auth;

use Illuminate\Foundation\Http\FormRequest;

class SignupSlugAvailableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'min:3', 'max:30'],
        ];
    }
}
