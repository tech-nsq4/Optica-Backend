<?php

namespace App\Http\Requests\Api\V1\Admin\Subscribers;

use Illuminate\Foundation\Http\FormRequest;

class OwnerResetSubscriberRequest extends FormRequest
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
            'verification_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
