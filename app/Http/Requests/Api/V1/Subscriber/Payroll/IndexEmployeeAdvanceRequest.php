<?php

namespace App\Http\Requests\Api\V1\Subscriber\Payroll;

use Illuminate\Foundation\Http\FormRequest;

class IndexEmployeeAdvanceRequest extends FormRequest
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
            'user_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
