<?php

namespace App\Http\Requests\Api\V1\Subscriber\Insurance;

use Illuminate\Foundation\Http\FormRequest;

class RecordClaimPaymentRequest extends FormRequest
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
            'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['sometimes', 'nullable', 'date'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }
}
