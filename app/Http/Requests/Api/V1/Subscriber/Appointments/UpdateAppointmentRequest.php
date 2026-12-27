<?php

namespace App\Http\Requests\Api\V1\Subscriber\Appointments;

use App\Enums\Subscriber\AppointmentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentRequest extends FormRequest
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
            'status' => ['sometimes', 'string', Rule::enum(AppointmentStatus::class)],
            'starts_at' => ['sometimes', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
            'send_reminder' => ['sometimes', 'boolean'],
        ];
    }
}
