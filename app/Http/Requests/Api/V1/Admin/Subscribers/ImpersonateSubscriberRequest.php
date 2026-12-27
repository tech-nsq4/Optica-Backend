<?php

namespace App\Http\Requests\Api\V1\Admin\Subscribers;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImpersonateSubscriberRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'mode' => ['sometimes', 'string', Rule::in(['read', 'full'])],
        ];
    }
}
