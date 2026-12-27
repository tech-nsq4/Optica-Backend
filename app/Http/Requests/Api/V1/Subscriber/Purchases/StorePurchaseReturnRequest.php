<?php

namespace App\Http\Requests\Api\V1\Subscriber\Purchases;

use App\Enums\Subscriber\SupplierPaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseReturnRequest extends FormRequest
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
            'return_date' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.purchase_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.qty' => ['required', 'integer', 'min:1'],
            'refund' => ['nullable', 'array'],
            'refund.amount' => ['required_with:refund', 'integer', 'min:1'],
            'refund.method' => ['required_with:refund', Rule::enum(SupplierPaymentMethod::class)],
            'refund.reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
