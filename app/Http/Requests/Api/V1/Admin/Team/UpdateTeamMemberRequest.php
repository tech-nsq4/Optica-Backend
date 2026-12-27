<?php

namespace App\Http\Requests\Api\V1\Admin\Team;

use App\Enums\Admin\AdminRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeamMemberRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', Rule::enum(AdminRole::class)],
            'two_factor_required' => ['sometimes', 'boolean'],
        ];
    }
}
