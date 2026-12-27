<?php

namespace App\Http\Requests\Api\V1\Subscriber\Appointments;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAppointmentRequest extends FormRequest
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
            'date' => ['sometimes', 'date'],
            'view' => ['sometimes', 'string', Rule::in(['day', 'week'])],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'examiner_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
