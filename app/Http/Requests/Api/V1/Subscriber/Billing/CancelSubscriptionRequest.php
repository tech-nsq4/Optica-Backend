<?php

namespace App\Http\Requests\Api\V1\Subscriber\Billing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelSubscriptionRequest extends FormRequest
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
            'reason' => [
                'nullable',
                'string',
                Rule::in(['price', 'missing_feature', 'closing', 'other']),
            ],
        ];
    }
}
