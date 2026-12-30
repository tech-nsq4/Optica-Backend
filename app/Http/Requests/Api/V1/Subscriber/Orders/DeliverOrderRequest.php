<?php

namespace App\Http\Requests\Api\V1\Subscriber\Orders;

use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeliverOrderRequest extends FormRequest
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
            'payments' => ['present', 'array'],
            'payments.*.method' => [
                'required',
                Rule::enum(PaymentMethod::class)->except([PaymentMethod::Insurance]),
            ],
            'payments.*.amount' => ['required', 'integer', 'min:1'],
            'payments.*.reference' => ['nullable', 'string', 'max:80'],
            'payments.*.status' => ['sometimes', Rule::enum(PaymentStatus::class)],
            'payments.*.meta' => ['sometimes', 'nullable', 'array'],
            'customer_checked' => ['sometimes', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('payments'))) {
            $this->merge([
                'payments' => array_map(
                    fn (mixed $payment): mixed => is_array($payment) ? PaymentMethod::withProviderMethod($payment) : $payment,
                    $this->input('payments'),
                ),
            ]);
        }

        if ($this->has('customer_checked')) {
            $this->merge([
                'customer_checked' => filter_var(
                    $this->input('customer_checked'),
                    FILTER_VALIDATE_BOOLEAN,
                    FILTER_NULL_ON_FAILURE,
                ),
            ]);
        }
    }
}
