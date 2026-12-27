<?php

namespace App\Http\Requests\Api\V1\Admin\Subscribers;

use App\Models\Subscriber\Subscriber;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSubscriberRequest extends FormRequest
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
        /** @var Subscriber $subscriber */
        $subscriber = $this->route('subscriber');

        return [
            'name' => ['sometimes', 'required', 'string', 'min:3', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'slug' => [
                'sometimes',
                'required',
                'alpha_dash',
                'min:3',
                'max:30',
                Rule::unique('subscribers', 'slug')->ignore($subscriber),
                Rule::notIn(['admin', 'www', 'api', 'app']),
            ],
            'vat_number' => ['nullable', 'regex:/^3\d{13}3$/'],
            'cr_number' => ['nullable', 'digits:10'],
            'city_id' => ['sometimes', 'required', 'integer', Rule::exists('cities', 'id')->whereNull('deleted_at')],
            'area_id' => [
                'nullable',
                'integer',
                Rule::exists('areas', 'id')
                    ->whereNull('deleted_at')
                    ->where(function ($query): void {
                        $cityId = $this->input('city_id') ?? $this->route('subscriber')?->city_id;
                        if ($cityId !== null) {
                            $query->where('city_id', $cityId);
                        }
                    }),
            ],
            'owner_name' => ['sometimes', 'required', 'string', 'min:3', 'max:120'],
            'owner_phone' => ['sometimes', 'required', 'regex:/^5\d{8}$/'],
            'owner_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('owner_phone')) {
            $this->merge([
                'owner_phone' => PhoneNormalizer::saudiMobile((string) $this->input('owner_phone')),
            ]);
        }
    }
}
