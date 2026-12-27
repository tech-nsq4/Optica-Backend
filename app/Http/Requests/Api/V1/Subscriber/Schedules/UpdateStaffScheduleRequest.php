<?php

namespace App\Http\Requests\Api\V1\Subscriber\Schedules;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStaffScheduleRequest extends FormRequest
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
            'branch_id' => ['sometimes', 'integer'],
            'examiner_id' => ['sometimes', 'integer'],
            'day_of_week' => ['sometimes', 'integer', 'min:0', 'max:6'],
            'starts_at' => ['sometimes', 'date_format:H:i'],
            'ends_at' => ['sometimes', 'date_format:H:i'],
        ];
    }
}
