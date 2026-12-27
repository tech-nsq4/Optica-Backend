<?php

namespace App\Http\Requests\Api\V1\Subscriber\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

class VoidFixedAssetRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
