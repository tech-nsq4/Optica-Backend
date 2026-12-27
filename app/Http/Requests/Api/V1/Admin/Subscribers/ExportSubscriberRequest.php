<?php

namespace App\Http\Requests\Api\V1\Admin\Subscribers;

use App\Enums\Shared\SubscriberStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExportSubscriberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in([
                'all',
                'overdue',
                ...array_column(SubscriberStatus::cases(), 'value'),
            ])],
            'plan' => ['sometimes', 'nullable', 'string', 'max:80'],
        ];
    }
}
