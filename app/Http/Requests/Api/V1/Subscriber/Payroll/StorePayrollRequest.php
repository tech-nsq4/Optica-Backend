<?php

namespace App\Http\Requests\Api\V1\Subscriber\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class StorePayrollRequest extends FormRequest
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
            'month' => ['required', 'date_format:Y-m'],
            'lines' => ['sometimes', 'array'],
            'lines.*.user_id' => ['required', 'integer', 'distinct'],
            'lines.*.salary' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'lines.*.advance_deduction' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }
}
