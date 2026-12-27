<?php

namespace App\Http\Requests\Api\V1\Subscriber\FollowUps;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexFollowUpRequest extends FormRequest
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
        $subscriberId = $this->user()?->subscriber_id;

        return [
            'branch_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where(
                    fn ($query) => $query->where('subscriber_id', $subscriberId)->whereNull('deleted_at'),
                ),
            ],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['open', 'closed'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
