<?php

namespace App\Http\Requests\Api\V1\Subscriber\Appointments;

use App\Enums\Subscriber\AppointmentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SlotsAppointmentRequest extends FormRequest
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
            'examiner_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'type' => ['sometimes', 'string', Rule::enum(AppointmentType::class)],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'duration_min' => ['sometimes', 'integer', 'min:5', 'max:180'],
        ];
    }
}
