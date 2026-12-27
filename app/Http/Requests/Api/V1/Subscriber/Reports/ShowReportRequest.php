<?php

namespace App\Http\Requests\Api\V1\Subscriber\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowReportRequest extends FormRequest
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
            'preset' => ['sometimes', 'nullable', Rule::in([
                'today', 'yesterday', '7d', 'week', 'month', 'lastMonth', 'quarter', 'lastQuarter', 'year', 'custom',
            ])],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'branch' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
