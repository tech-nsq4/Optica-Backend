<?php

namespace App\Http\Requests\Api\V1\Admin\Locations;

use App\Models\Shared\Area;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAreaRequest extends FormRequest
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
        /** @var Area $area */
        $area = $this->route('area');
        $cityId = $this->input('city_id', $area->city_id);

        return [
            'city_id' => ['sometimes', 'required', 'integer', Rule::exists('cities', 'id')->whereNull('deleted_at')],
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'name_ar' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'slug' => [
                'sometimes',
                'required',
                'alpha_dash',
                'min:2',
                'max:50',
                Rule::unique('areas', 'slug')
                    ->ignore($area)
                    ->where(fn ($q) => $q->where('city_id', $cityId)),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:10000'],
        ];
    }
}
