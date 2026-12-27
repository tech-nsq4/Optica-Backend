<?php

namespace App\Http\Requests\Api\V1\Admin\Subscribers;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeSubscriberPlanRequest extends FormRequest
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
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->whereNull('deleted_at')],
            'effective' => ['sometimes', 'string', Rule::in(['now', 'renewal'])],
        ];
    }
}
