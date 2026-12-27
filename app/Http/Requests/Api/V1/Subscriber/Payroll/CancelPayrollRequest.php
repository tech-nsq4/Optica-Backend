<?php

namespace App\Http\Requests\Api\V1\Subscriber\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class CancelPayrollRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
