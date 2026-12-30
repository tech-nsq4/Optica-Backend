<?php

namespace App\Http\Requests\Api\V1\Subscriber\Team;

use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeamMemberRequest extends FormRequest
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
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^5\d{8}$/'],
            'username' => ['sometimes', 'nullable', 'string', 'min:3', 'max:30', 'regex:/^[A-Za-z][A-Za-z0-9._-]*$/'],
            'email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'password' => ['required', 'string', 'min:8', 'regex:/\d/', 'confirmed'],
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'employee_no' => ['sometimes', 'nullable', 'string', 'max:40'],
            'national_id' => ['sometimes', 'nullable', 'string', 'regex:/^[12]\d{9}$/'],
            'role_id' => ['required', 'integer'],
            'all_branches' => ['sometimes', 'boolean'],
            'is_system_admin' => ['sometimes', 'boolean'],
            'commission_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'salary' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'branch_scope' => ['required_without:all_branches', 'string', Rule::in(['all', 'some'])],
            'branch_ids' => ['required_if:branch_scope,some', 'array', 'min:1'],
            'branch_ids.*' => ['integer'],
            'default_branch_id' => ['required_if:branch_scope,some', 'nullable', 'integer'],
            'must_change_password' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'login_hours' => ['sometimes', 'nullable', 'array'],
            'overrides' => ['sometimes', 'array'],
            'overrides.*.permission' => ['required_with:overrides', 'string'],
            'overrides.*.effect' => ['required_with:overrides', 'string', Rule::in(['allow', 'deny'])],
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
