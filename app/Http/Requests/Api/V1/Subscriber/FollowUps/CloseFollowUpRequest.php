<?php

namespace App\Http\Requests\Api\V1\Subscriber\FollowUps;

use App\Enums\Subscriber\ExamFollowUpCloseReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CloseFollowUpRequest extends FormRequest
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
            'reason' => ['required', 'string', Rule::enum(ExamFollowUpCloseReason::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
