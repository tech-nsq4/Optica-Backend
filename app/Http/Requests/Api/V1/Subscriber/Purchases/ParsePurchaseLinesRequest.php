<?php

namespace App\Http\Requests\Api\V1\Subscriber\Purchases;

use Illuminate\Foundation\Http\FormRequest;

class ParsePurchaseLinesRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx'],
        ];
    }
}
