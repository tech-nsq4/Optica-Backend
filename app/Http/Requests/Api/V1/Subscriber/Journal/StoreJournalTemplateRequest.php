<?php

namespace App\Http\Requests\Api\V1\Subscriber\Journal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJournalTemplateRequest extends FormRequest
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
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => [$required, 'array', 'min:2', 'max:50'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.side' => ['required', Rule::in(['debit', 'credit'])],
            'lines.*.amount' => ['nullable', 'integer', 'min:1', 'max:10000000000'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
