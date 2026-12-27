<?php

namespace App\Http\Requests\Api\V1\Subscriber\Schedules;

use Illuminate\Foundation\Http\FormRequest;

class IndexStaffScheduleRequest extends FormRequest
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
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'examiner_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
