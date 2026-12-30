<?php

namespace App\Http\Requests\Api\V1\Subscriber\Sales;

use App\Enums\Subscriber\FrameSource;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleRequest extends FormRequest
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
        $subscriberId = $this->user()?->subscriber_id;

        return [
            'idempotency_key' => ['required', 'uuid'],
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at'),
                ),
            ],
            'customer_id' => [
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('archived_at'),
                ),
            ],
            'prescription_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('prescriptions', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId),
                ),
            ],
            'salesperson_id' => ['sometimes', 'nullable', 'integer'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('archived_at'),
                ),
            ],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:1000'],
            'discount' => ['sometimes', 'integer', 'min:0'],
            'insurance_share' => ['sometimes', 'integer', 'min:0'],
            'preauth_id' => ['sometimes', 'nullable', 'integer'],
            'order' => ['sometimes', 'nullable', 'array'],
            'order.lab_id' => [
                'required_with:order',
                'integer',
                Rule::exists('labs', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)
                        ->where('is_active', true)
                        ->whereNull('deleted_at'),
                ),
            ],
            'order.due_at' => ['required_with:order', 'date', 'after_or_equal:today'],
            'order.deposit_pct' => ['required_with:order', 'integer', Rule::in([25, 30, 50, 75, 100])],
            'order.lab_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'order.lab_ref' => ['sometimes', 'nullable', 'string', 'max:80'],
            'order.seg_height' => ['sometimes', 'nullable', 'string', 'max:40'],
            'order.lens_type_id' => ['sometimes', 'nullable', 'integer'],
            'order.coating_ids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'order.coating_ids.*' => ['integer', 'distinct'],
            'order.tint' => ['sometimes', 'nullable', 'string', 'max:60'],
            'order.pd_right' => ['sometimes', 'nullable', 'numeric', 'min:10', 'max:50', 'decimal:0,1'],
            'order.pd_left' => ['sometimes', 'nullable', 'numeric', 'min:10', 'max:50', 'decimal:0,1'],
            'order.seg_height_right' => ['sometimes', 'nullable', 'numeric', 'min:5', 'max:50', 'decimal:0,1'],
            'order.seg_height_left' => ['sometimes', 'nullable', 'numeric', 'min:5', 'max:50', 'decimal:0,1'],
            'order.frame_source' => ['sometimes', 'nullable', Rule::enum(FrameSource::class)],
            'order.prescription_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('prescriptions', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId),
                ),
            ],
            'order.prescription_snapshot' => ['sometimes', 'nullable', 'array'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            'payments.*.amount' => ['required', 'integer', 'min:1'],
            'payments.*.reference' => ['nullable', 'string', 'max:80'],
            'payments.*.status' => ['sometimes', Rule::enum(PaymentStatus::class)],
            'payments.*.meta' => ['sometimes', 'nullable', 'array'],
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
    }
}
