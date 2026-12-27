<?php

namespace App\Http\Requests\Api\V1\Subscriber\Journal;

use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\LedgerAccountType;
use App\Enums\Subscriber\TreasuryAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLedgerAccountRequest extends FormRequest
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
            'code' => ['sometimes', 'string', 'max:40'],
            'name' => ['sometimes', 'string', 'max:190'],
            'type' => ['sometimes', 'string', Rule::enum(LedgerAccountType::class)],
            'parent_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'treasury' => ['sometimes', 'nullable', 'string', Rule::enum(TreasuryAccount::class)],
            'role' => ['sometimes', 'nullable', 'string', Rule::enum(LedgerAccountRole::class)],
            'active' => ['sometimes'],
        ];
    }
}
