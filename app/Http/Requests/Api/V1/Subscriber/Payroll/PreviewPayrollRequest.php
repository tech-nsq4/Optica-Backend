<?php

namespace App\Http\Requests\Api\V1\Subscriber\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class PreviewPayrollRequest extends FormRequest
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
        ];
    }
}
