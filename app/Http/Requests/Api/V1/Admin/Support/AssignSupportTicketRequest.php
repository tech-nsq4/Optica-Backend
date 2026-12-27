<?php

namespace App\Http\Requests\Api\V1\Admin\Support;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignSupportTicketRequest extends FormRequest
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
            'assignee_id' => [
                'present',
                'nullable',
                'integer',
                Rule::exists('admins', 'id')->where(fn ($query) => $query->whereNull('deleted_at')),
            ],
        ];
    }
}
