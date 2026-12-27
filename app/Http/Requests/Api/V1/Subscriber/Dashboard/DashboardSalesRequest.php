<?php

namespace App\Http\Requests\Api\V1\Subscriber\Dashboard;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardSalesRequest extends FormRequest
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
            'days' => ['required', 'integer', Rule::in([14, 30, 90])],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'branch' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
