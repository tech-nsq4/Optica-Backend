<?php

namespace App\Http\Requests\Api\V1\Subscriber\Transfers;

use App\Enums\Subscriber\TransferStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTransferRequest extends FormRequest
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
            'box' => ['sometimes', 'nullable', 'string', Rule::in(['incoming', 'outgoing'])],
            'status' => ['sometimes', 'nullable', 'string', Rule::enum(TransferStatus::class)],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
