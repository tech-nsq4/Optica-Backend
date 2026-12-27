<?php

namespace App\Http\Requests\Api\V1\Subscriber\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UploadLogoRequest extends FormRequest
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
            'logo' => ['required', 'file', 'max:2048', 'mimes:png,svg,webp'],
        ];
    }
}
