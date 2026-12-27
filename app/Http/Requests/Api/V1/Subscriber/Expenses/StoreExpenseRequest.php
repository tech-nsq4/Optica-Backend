<?php

namespace App\Http\Requests\Api\V1\Subscriber\Expenses;

use App\Enums\Subscriber\ExpenseCategory;
use App\Enums\Subscriber\ExpensePaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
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
            'branch_id' => ['required', 'integer'],
            'expense_date' => ['required', 'date'],
            'category' => ['required', 'string', Rule::in([...$categoryValues, ...$categoryLabels])],
            'description' => ['nullable', 'string', 'max:500'],
            'amount' => ['required', 'integer', 'min:1'],
            'tax' => ['sometimes', 'integer', 'min:0'],
            'method' => ['required', 'string', Rule::enum(ExpensePaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
