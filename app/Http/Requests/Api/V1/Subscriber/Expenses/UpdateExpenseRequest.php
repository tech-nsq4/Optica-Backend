<?php

namespace App\Http\Requests\Api\V1\Subscriber\Expenses;

use App\Enums\Subscriber\ExpenseCategory;
use App\Enums\Subscriber\ExpensePaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateExpenseRequest extends FormRequest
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
            'branch_id' => ['sometimes', 'integer'],
            'expense_date' => ['sometimes', 'date'],
            'category' => ['sometimes', 'string', Rule::in([...$categoryValues, ...$categoryLabels])],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'amount' => ['sometimes', 'integer', 'min:1'],
            'tax' => ['sometimes', 'integer', 'min:0'],
            'method' => ['sometimes', 'string', Rule::enum(ExpensePaymentMethod::class)],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
