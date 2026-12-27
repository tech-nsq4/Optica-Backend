<?php

namespace App\Http\Requests\Api\V1\Subscriber\Prescriptions;

use App\Http\Requests\Api\V1\Subscriber\Prescriptions\Concerns\ValidatesPrescriptionFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AmendPrescriptionRequest extends FormRequest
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
        return array_merge($this->prescriptionFieldRules(requireCore: false), [
            'amend_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $this->withPrescriptionValidator($validator, requireEyeSph: false);
    }
}
