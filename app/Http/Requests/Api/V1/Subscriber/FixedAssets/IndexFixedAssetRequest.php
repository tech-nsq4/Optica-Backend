<?php

namespace App\Http\Requests\Api\V1\Subscriber\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

class IndexFixedAssetRequest extends FormRequest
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
            'branch_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,fully_depreciated,disposed,voided'],
        ];
    }
}
