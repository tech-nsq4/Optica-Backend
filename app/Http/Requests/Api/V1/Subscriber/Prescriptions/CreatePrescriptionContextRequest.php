<?php

namespace App\Http\Requests\Api\V1\Subscriber\Prescriptions;

use Illuminate\Foundation\Http\FormRequest;

class CreatePrescriptionContextRequest extends FormRequest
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
            'customer_id' => ['sometimes', 'nullable', 'integer'],
            'appointment_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
