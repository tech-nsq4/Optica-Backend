<?php

namespace App\Http\Requests\Api\V1\Subscriber\Payroll;

use App\Enums\Subscriber\TreasuryAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeAdvanceRequest extends FormRequest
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
            'user_id' => ['required', 'integer'],
            'advance_date' => ['required', 'date'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'account' => ['required', Rule::enum(TreasuryAccount::class)],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
