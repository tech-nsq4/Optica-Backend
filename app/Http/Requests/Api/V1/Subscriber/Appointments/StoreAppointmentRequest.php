<?php

namespace App\Http\Requests\Api\V1\Subscriber\Appointments;

use App\Enums\Subscriber\AppointmentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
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
            'customer_id' => ['required', 'integer'],
            'examiner_id' => ['required', 'integer'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'type' => ['required', 'string', Rule::enum(AppointmentType::class)],
            'starts_at' => ['required', 'date'],
            'duration_min' => ['sometimes', 'integer', 'min:5', 'max:180'],
            'order_id' => ['sometimes', 'nullable', 'integer'],
            'send_reminder' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
