<?php

namespace App\Http\Requests\Api\V1\Subscriber\Orders;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexOrderRequest extends FormRequest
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
            'lab_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('labs', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at'),
                ),
            ],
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
            'late' => ['sometimes', 'boolean'],
            'view' => ['sometimes', 'string', Rule::in(['board'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('late')) {
            $this->merge([
                'late' => filter_var($this->input('late'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            ]);
        }
    }
}
