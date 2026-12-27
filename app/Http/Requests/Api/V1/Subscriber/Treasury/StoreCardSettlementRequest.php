<?php

namespace App\Http\Requests\Api\V1\Subscriber\Treasury;

use App\Enums\Subscriber\CardNetwork;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCardSettlementRequest extends FormRequest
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
            'branch_id' => ['required', 'integer'],
            'network' => ['sometimes', Rule::enum(CardNetwork::class)],
            'settle_date' => ['required', 'date'],
            'gross' => ['required', 'integer', 'min:1'],
            'fee' => ['sometimes', 'integer', 'min:0'],
            'fee_tax' => ['sometimes', 'integer', 'min:0'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
