<?php

namespace App\Http\Requests\Api\V1\Admin\Subscribers;

use App\Enums\Shared\SubscriberStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeSubscriberStatusRequest extends FormRequest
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
            'status' => ['required', Rule::enum(SubscriberStatus::class)],
            'reason' => [
                Rule::requiredIf(fn (): bool => $this->input('status') === SubscriberStatus::Suspended->value),
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }
}
