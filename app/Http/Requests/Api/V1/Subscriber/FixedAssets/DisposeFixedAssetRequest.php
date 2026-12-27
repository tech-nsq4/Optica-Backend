<?php

namespace App\Http\Requests\Api\V1\Subscriber\FixedAssets;

use App\Enums\Subscriber\TreasuryAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DisposeFixedAssetRequest extends FormRequest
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
            'disposed_at' => ['required', 'date'],
            'proceeds' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'vat' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'account' => ['nullable', Rule::enum(TreasuryAccount::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
