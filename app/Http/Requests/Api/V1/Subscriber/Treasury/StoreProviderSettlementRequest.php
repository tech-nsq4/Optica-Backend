<?php

namespace App\Http\Requests\Api\V1\Subscriber\Treasury;

use App\Enums\Subscriber\BnplProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProviderSettlementRequest extends FormRequest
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
        $values = array_map(fn (BnplProvider $p): string => $p->value, BnplProvider::cases());
        $labels = array_map(fn (BnplProvider $p): string => $p->labelAr(), BnplProvider::cases());

        return [
            'branch_id' => ['required', 'integer'],
            'provider' => ['required', 'string', Rule::in([...$values, ...$labels])],
            'settle_date' => ['required', 'date'],
            'gross' => ['required', 'integer', 'min:1'],
            'fee' => ['sometimes', 'integer', 'min:0'],
            'fee_tax' => ['sometimes', 'integer', 'min:0'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
