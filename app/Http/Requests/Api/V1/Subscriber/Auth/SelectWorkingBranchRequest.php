<?php

namespace App\Http\Requests\Api\V1\Subscriber\Auth;

use Illuminate\Foundation\Http\FormRequest;

class SelectWorkingBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer'],
        ];
    }
}
