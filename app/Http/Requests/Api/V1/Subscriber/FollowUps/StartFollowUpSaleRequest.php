<?php

namespace App\Http\Requests\Api\V1\Subscriber\FollowUps;

use Illuminate\Foundation\Http\FormRequest;

class StartFollowUpSaleRequest extends FormRequest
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
        return [];
    }
}
