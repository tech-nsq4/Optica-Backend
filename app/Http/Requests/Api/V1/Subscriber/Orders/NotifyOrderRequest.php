<?php

namespace App\Http\Requests\Api\V1\Subscriber\Orders;

use Illuminate\Foundation\Http\FormRequest;

class NotifyOrderRequest extends FormRequest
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
            'message' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
