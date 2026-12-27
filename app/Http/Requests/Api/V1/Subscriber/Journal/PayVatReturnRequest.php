<?php

namespace App\Http\Requests\Api\V1\Subscriber\Journal;

use App\Enums\Subscriber\TreasuryAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayVatReturnRequest extends FormRequest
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
            'account' => ['required', Rule::enum(TreasuryAccount::class)],
            'paid_at' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:120'],
        ];
    }
}
