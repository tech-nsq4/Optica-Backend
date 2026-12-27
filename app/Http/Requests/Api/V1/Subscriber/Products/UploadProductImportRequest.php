<?php

namespace App\Http\Requests\Api\V1\Subscriber\Products;

use Illuminate\Foundation\Http\FormRequest;

class UploadProductImportRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
        ];
    }
}
