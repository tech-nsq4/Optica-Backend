<?php

namespace App\Http\Requests\Api\V1\Subscriber\Products;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductStockRequest extends FormRequest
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
            'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_cost' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
