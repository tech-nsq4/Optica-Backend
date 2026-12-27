<?php

namespace App\Http\Requests\Api\V1\Subscriber\Pos;

use Illuminate\Foundation\Http\FormRequest;

class IndexPosProductRequest extends FormRequest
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
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'category' => ['sometimes', 'nullable'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
