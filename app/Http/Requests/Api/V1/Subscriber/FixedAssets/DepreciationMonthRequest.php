<?php

namespace App\Http\Requests\Api\V1\Subscriber\FixedAssets;

use Illuminate\Foundation\Http\FormRequest;

class DepreciationMonthRequest extends FormRequest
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
            'month' => ['required', 'date_format:Y-m'],
        ];
    }
}
