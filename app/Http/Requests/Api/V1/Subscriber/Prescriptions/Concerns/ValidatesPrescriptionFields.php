<?php

namespace App\Http\Requests\Api\V1\Subscriber\Prescriptions\Concerns;

use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesPrescriptionFields
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function prescriptionFieldRules(bool $requireCore = true): array
    {
        $statusFinal = $this->input('status', PrescriptionStatus::Final->value) === PrescriptionStatus::Final->value;

        return [
            'customer_id' => [$requireCore ? 'required' : 'sometimes', 'integer'],
            'examiner_id' => ['sometimes', 'nullable', 'integer'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'appointment_id' => ['sometimes', 'nullable', 'integer'],
            'type' => [$requireCore ? 'required' : 'sometimes', 'string', Rule::enum(PrescriptionType::class)],
            'status' => ['sometimes', 'string', Rule::enum(PrescriptionStatus::class)],
            'needs_glasses' => ['sometimes', 'boolean'],
            'examined_at' => ['sometimes', 'nullable', 'date'],

            'od_sph' => ['nullable', 'numeric', 'between:-30,30', 'multiple_of:0.25'],
            'od_cyl' => ['nullable', 'numeric', 'between:-10,10', 'multiple_of:0.25'],
            'od_axis' => ['nullable', 'integer', 'between:0,180', 'required_with:od_cyl'],
            'od_add' => ['nullable', 'numeric', 'between:0.5,4', 'multiple_of:0.25'],
            'od_prism' => ['nullable', 'numeric', 'between:0,20', 'multiple_of:0.25'],
            'od_base' => ['nullable', 'string', 'max:20'],
            'od_va' => ['nullable', 'string', 'max:20'],

            'os_sph' => ['nullable', 'numeric', 'between:-30,30', 'multiple_of:0.25'],
            'os_cyl' => ['nullable', 'numeric', 'between:-10,10', 'multiple_of:0.25'],
            'os_axis' => ['nullable', 'integer', 'between:0,180', 'required_with:os_cyl'],
            'os_add' => ['nullable', 'numeric', 'between:0.5,4', 'multiple_of:0.25'],
            'os_prism' => ['nullable', 'numeric', 'between:0,20', 'multiple_of:0.25'],
            'os_base' => ['nullable', 'string', 'max:20'],
            'os_va' => ['nullable', 'string', 'max:20'],

            'pd_far' => [$requireCore && $statusFinal ? 'required' : 'nullable', 'numeric', 'between:40,80'],
            'pd_near' => ['nullable', 'numeric', 'between:40,80'],
            'pd_od' => ['nullable', 'numeric', 'between:20,40'],
            'pd_os' => ['nullable', 'numeric', 'between:20,40'],

            'iop_od' => ['nullable', 'numeric', 'between:5,40'],
            'iop_os' => ['nullable', 'numeric', 'between:5,40'],
            'k_readings' => ['nullable', 'string', 'max:120'],
            'cl_bc' => ['nullable', 'numeric', 'between:6,10'],
            'cl_dia' => ['nullable', 'numeric', 'between:10,16'],
            'cl_brand' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function withPrescriptionValidator(Validator $validator, bool $requireEyeSph = true): void
    {
        $validator->after(function (Validator $validator) use ($requireEyeSph): void {
            $status = (string) $this->input('status', PrescriptionStatus::Final->value);
            $type = (string) $this->input('type', '');

            if ($requireEyeSph
                && $status === PrescriptionStatus::Final->value
                && blank($this->input('od_sph'))
                && blank($this->input('os_sph'))
            ) {
                $validator->errors()->add('od_sph', 'At least one of OD SPH or OS SPH is required.');
            }

            if ($type === PrescriptionType::Progressive->value
                && $status === PrescriptionStatus::Final->value
                && blank($this->input('od_add'))
                && blank($this->input('os_add'))
            ) {
                $validator->errors()->add('od_add', 'ADD is required for progressive prescriptions.');
            }
        });
    }
}
