<?php

namespace App\Http\Requests\Api\V1\Subscriber\Journal;

use Illuminate\Foundation\Http\FormRequest;

class FinancialStatementRequest extends FormRequest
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
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'as_of' => ['sometimes', 'nullable', 'date'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'include_zero' => ['sometimes', 'nullable', 'boolean'],
        ];
    }
}
