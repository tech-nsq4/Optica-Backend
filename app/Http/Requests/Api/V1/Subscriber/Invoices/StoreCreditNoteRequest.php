<?php

namespace App\Http\Requests\Api\V1\Subscriber\Invoices;

use App\Enums\Subscriber\ReturnReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCreditNoteRequest extends FormRequest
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
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.invoice_line_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'integer', 'min:1'],
            'lines.*.restock' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', Rule::enum(ReturnReason::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'refund_method' => ['required', 'string', Rule::in(['original', 'cash', 'store_credit'])],
            'approval_pin' => ['sometimes', 'nullable', 'string', 'min:4', 'max:12'],
        ];
    }
}
