<?php

namespace App\Http\Requests\Api\V1\Subscriber\Team;

use Illuminate\Foundation\Http\FormRequest;

class ResetTeamPasswordRequest extends FormRequest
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
            'password' => ['required', 'string', 'min:8', 'regex:/\d/'],
            'must_change' => ['sometimes', 'boolean'],
            'logout_all' => ['sometimes', 'boolean'],
        ];
    }
}
