<?php

namespace App\Http\Requests\Api\V1\Subscriber\Journal;

use Illuminate\Foundation\Http\FormRequest;

class StoreJournalEntryRequest extends FormRequest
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
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.debit' => ['sometimes', 'integer', 'min:0'],
            'lines.*.credit' => ['sometimes', 'integer', 'min:0'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.employee' => ['nullable', 'string', 'max:120'],
            'lines.*.branch_id' => ['nullable', 'integer'],
        ];
    }
}
