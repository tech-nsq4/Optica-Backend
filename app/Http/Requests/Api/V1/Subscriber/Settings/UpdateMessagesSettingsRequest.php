<?php

namespace App\Http\Requests\Api\V1\Subscriber\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMessagesSettingsRequest extends FormRequest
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
            'order_ready' => ['sometimes', 'array'],
            'order_ready.enabled' => ['sometimes', 'boolean'],
            'order_ready.template' => ['sometimes', 'string', 'max:1000'],
            'appointment_reminder' => ['sometimes', 'array'],
            'appointment_reminder.enabled' => ['sometimes', 'boolean'],
            'appointment_reminder.template' => ['sometimes', 'string', 'max:1000'],
            'annual_exam_reminder' => ['sometimes', 'array'],
            'annual_exam_reminder.enabled' => ['sometimes', 'boolean'],
            'annual_exam_reminder.template' => ['sometimes', 'string', 'max:1000'],
        ];
    }
}
