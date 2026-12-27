<?php

namespace App\Http\Requests\Api\V1\Subscriber\Inventory;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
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
            'name' => [
                'required',
                'string',
                'min:2',
                'max:150',
                Rule::unique('suppliers', 'name')
                    ->where(fn ($q) => $q->where('subscriber_id', $subscriberId)->whereNull('deleted_at')),
            ],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'vat_number' => ['nullable', 'string', 'max:20'],
            'payment_terms_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
