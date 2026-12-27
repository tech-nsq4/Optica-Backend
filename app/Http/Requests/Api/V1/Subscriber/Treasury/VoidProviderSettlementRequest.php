<?php

namespace App\Http\Requests\Api\V1\Subscriber\Treasury;

use Illuminate\Foundation\Http\FormRequest;

class VoidProviderSettlementRequest extends FormRequest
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
