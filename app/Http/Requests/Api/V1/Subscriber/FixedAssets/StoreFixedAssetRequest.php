<?php

namespace App\Http\Requests\Api\V1\Subscriber\FixedAssets;

use App\Enums\Subscriber\FixedAssetAcquisition;
use App\Enums\Subscriber\TreasuryAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFixedAssetRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:60'],
            'acquisition_type' => ['required', Rule::enum(FixedAssetAcquisition::class)],
            'acquired_at' => ['required', 'date'],
            'cost' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'vat' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'salvage_value' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'],
            'opening_depreciation' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'payment_account' => ['nullable', Rule::enum(TreasuryAccount::class)],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
