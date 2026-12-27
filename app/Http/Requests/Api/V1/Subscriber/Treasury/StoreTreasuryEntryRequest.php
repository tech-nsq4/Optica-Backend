<?php

namespace App\Http\Requests\Api\V1\Subscriber\Treasury;

use App\Enums\Subscriber\TreasuryAccount;
use App\Enums\Subscriber\TreasuryEntryKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTreasuryEntryRequest extends FormRequest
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
            'branch_id' => ['required', 'integer'],
            'entry_date' => ['required', 'date'],
            'kind' => ['required', 'string', Rule::enum(TreasuryEntryKind::class)],
            'account' => ['required', 'string', Rule::enum(TreasuryAccount::class)],
            'target_account' => ['nullable', 'string', Rule::enum(TreasuryAccount::class)],
            'counter_account_id' => ['nullable', 'integer'],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
