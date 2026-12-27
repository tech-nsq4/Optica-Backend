<?php

namespace App\Http\Requests\Api\V1\Subscriber\Orders;

use App\Enums\Subscriber\OrderStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStageRequest extends FormRequest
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
            'stage' => ['required', 'string', Rule::enum(OrderStage::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'due_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
