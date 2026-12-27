<?php

namespace App\Http\Requests\Api\V1\Subscriber\Purchases;

use App\Enums\Subscriber\SupplierPaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayPurchaseRequest extends FormRequest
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
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::enum(SupplierPaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
