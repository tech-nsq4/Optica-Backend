<?php

namespace App\Http\Requests\Api\V1\Subscriber\Purchases;

use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\PurchasePriceMode;
use App\Enums\Subscriber\SupplierPaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequest extends FormRequest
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
            'status' => ['sometimes', 'string', Rule::in([PurchaseInvoiceStatus::Draft->value, PurchaseInvoiceStatus::Posted->value])],
            'supplier_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'supplier_invoice_no' => ['nullable', 'string', 'max:100'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'price_mode' => ['sometimes', 'string', Rule::enum(PurchasePriceMode::class)],
            'discount' => ['sometimes', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'integer', 'min:1'],
            'lines.*.unit_cost' => ['required', 'integer', 'min:0'],
            'payment' => ['sometimes', 'nullable', 'array'],
            'payment.amount' => ['required_with:payment', 'integer', 'min:1'],
            'payment.method' => ['required_with:payment', Rule::enum(SupplierPaymentMethod::class)],
            'payment.reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
