<?php

namespace App\Http\Requests\Api\V1\Admin\Support;

use App\Enums\Admin\SupportTicketPriority;
use App\Enums\Admin\SupportTicketStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexSupportTicketRequest extends FormRequest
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
            'status' => ['sometimes', 'nullable', Rule::enum(SupportTicketStatus::class)],
            'priority' => ['sometimes', 'nullable', Rule::enum(SupportTicketPriority::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'assignee_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
