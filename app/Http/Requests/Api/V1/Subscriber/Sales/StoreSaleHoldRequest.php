<?php

namespace App\Http\Requests\Api\V1\Subscriber\Sales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSaleHoldRequest extends FormRequest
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
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at'),
                ),
            ],
            'label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'prescription_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('prescriptions', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId),
                ),
            ],
            'payload' => ['required', 'array'],
        ];
    }
}
