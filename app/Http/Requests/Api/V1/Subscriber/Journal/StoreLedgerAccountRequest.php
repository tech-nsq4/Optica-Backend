<?php

namespace App\Http\Requests\Api\V1\Subscriber\Journal;

use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\LedgerAccountType;
use App\Enums\Subscriber\TreasuryAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLedgerAccountRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:190'],
            'type' => ['required', 'string', Rule::enum(LedgerAccountType::class)],
            'parent_code' => ['nullable', 'string', 'max:40'],
            'treasury' => ['nullable', 'string', Rule::enum(TreasuryAccount::class)],
            'role' => ['nullable', 'string', Rule::enum(LedgerAccountRole::class)],
            'active' => ['sometimes'],
        ];
    }
}
