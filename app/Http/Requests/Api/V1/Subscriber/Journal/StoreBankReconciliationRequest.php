<?php

namespace App\Http\Requests\Api\V1\Subscriber\Journal;

use Illuminate\Foundation\Http\FormRequest;

class StoreBankReconciliationRequest extends FormRequest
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
            'month' => ['required', 'date_format:Y-m'],
            'account_id' => ['nullable', 'integer'],
            'statement_opening' => ['required', 'integer', 'min:-100000000000', 'max:100000000000'],
            'statement_closing' => ['required', 'integer', 'min:-100000000000', 'max:100000000000'],
            'file' => ['required_without:lines', 'file', 'max:5120', 'mimes:csv,txt'],
            'lines' => ['required_without:file', 'array', 'max:2000'],
            'lines.*.date' => ['required', 'date'],
            'lines.*.amount' => ['required', 'integer', 'not_in:0', 'min:-100000000000', 'max:100000000000'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.reference' => ['nullable', 'string', 'max:120'],
        ];
    }
}
