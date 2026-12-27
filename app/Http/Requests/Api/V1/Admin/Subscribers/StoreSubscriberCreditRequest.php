<?php

namespace App\Http\Requests\Api\V1\Admin\Subscribers;

use Illuminate\Foundation\Http\FormRequest;

class StoreSubscriberCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
