<?php

namespace App\Http\Requests\Api\V1\Subscriber\Transfers;

use Illuminate\Foundation\Http\FormRequest;

class StoreTransferRequest extends FormRequest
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
            'from_branch_id' => ['sometimes', 'nullable', 'integer'],
            'to_branch_id' => ['required', 'integer', 'different:from_branch_id'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ];
    }
}
