<?php

namespace App\Http\Requests\Api\V1\Subscriber\Prescriptions;

use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPrescriptionRequest extends FormRequest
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
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'period' => ['sometimes', 'nullable', 'string', Rule::in(['all', 'today', 'week', 'month'])],
            'examiner_id' => ['sometimes', 'nullable', 'integer'],
            'customer_id' => ['sometimes', 'nullable', 'integer'],
            'type' => ['sometimes', 'nullable', 'string', Rule::enum(PrescriptionType::class)],
            'status' => ['sometimes', 'nullable', 'string', Rule::enum(PrescriptionStatus::class)],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
