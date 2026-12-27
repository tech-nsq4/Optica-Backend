<?php

namespace App\Http\Requests\Api\V1\Subscriber\Prescriptions;

use App\Http\Requests\Api\V1\Subscriber\Prescriptions\Concerns\ValidatesPrescriptionFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StorePrescriptionRequest extends FormRequest
{
    use ValidatesPrescriptionFields;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->prescriptionFieldRules(requireCore: true);
    }

    public function withValidator(Validator $validator): void
    {
        $this->withPrescriptionValidator($validator);
    }
}
