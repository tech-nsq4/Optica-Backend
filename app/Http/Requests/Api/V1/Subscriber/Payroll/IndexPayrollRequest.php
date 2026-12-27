<?php

namespace App\Http\Requests\Api\V1\Subscriber\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class IndexPayrollRequest extends FormRequest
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
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'year' => ['sometimes', 'nullable', 'integer', 'min:2000', 'max:2100'],
        ];
    }
}
