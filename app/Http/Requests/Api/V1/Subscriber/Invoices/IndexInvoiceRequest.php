<?php

namespace App\Http\Requests\Api\V1\Subscriber\Invoices;

use App\Enums\Subscriber\InvoiceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexInvoiceRequest extends FormRequest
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
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'type' => ['sometimes', 'nullable', 'string', Rule::enum(InvoiceType::class)],
            'zatca' => ['sometimes', 'nullable', 'string', Rule::in(['pending', 'reported', 'failed', 'issue'])],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'customer_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('archived_at'),
                ),
            ],
            'branch_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at'),
                ),
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
