<?php

namespace App\Http\Requests\Api\V1\Subscriber\Expenses;

use App\Enums\Subscriber\ExpenseCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexExpenseRequest extends FormRequest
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
        $categoryValues = array_map(
            fn (ExpenseCategory $category): string => $category->value,
            ExpenseCategory::cases(),
        );
        $categoryLabels = array_map(
            fn (ExpenseCategory $category): string => $category->labelAr(),
            ExpenseCategory::cases(),
        );

        return [
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'category' => ['sometimes', 'nullable', 'string', Rule::in([...$categoryValues, ...$categoryLabels])],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
