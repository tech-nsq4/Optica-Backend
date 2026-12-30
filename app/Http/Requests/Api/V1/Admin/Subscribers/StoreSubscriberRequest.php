<?php

namespace App\Http\Requests\Api\V1\Admin\Subscribers;

use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreSubscriberRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'slug' => ['nullable', 'alpha_dash', 'min:3', 'max:30', 'unique:subscribers,slug', Rule::notIn(['admin', 'www', 'api', 'app'])],
            'vat_number' => ['nullable', 'regex:/^3\d{13}3$/'],
            'cr_number' => ['nullable', 'digits:10'],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->whereNull('deleted_at')],
            'area_id' => [
                'nullable',
                'integer',
                Rule::exists('areas', 'id')
                    ->whereNull('deleted_at')
                    ->where(fn ($query) => $query->where('city_id', $this->input('city_id'))),
            ],
            'owner_name' => ['required', 'string', 'min:3', 'max:120'],
            'owner_phone' => ['required', 'regex:/^5\d{8}$/'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_password' => ['nullable', 'string', 'confirmed', Password::min(8)->numbers()],
            'owner_must_change_password' => ['sometimes', 'boolean'],
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->whereNull('deleted_at')],
            'branch_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'start_mode' => ['nullable', Rule::in(['trial_7', 'trial_14', 'trial_30', 'paid'])],
            'discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'billing_period' => ['nullable', Rule::in(['monthly', 'yearly'])],
            'create_default_roles' => ['sometimes', 'boolean'],
            'seed_sample_catalog' => ['sometimes', 'boolean'],
            'send_welcome_message' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('owner_phone')) {
            $this->merge([
                'owner_phone' => PhoneNormalizer::saudiMobile((string) $this->input('owner_phone')),
            ]);
        }

        if (! $this->filled('start_mode') && $this->has('trial_days')) {
            $this->merge([
                'start_mode' => match ((int) $this->input('trial_days')) {
                    7 => 'trial_7',
                    30 => 'trial_30',
                    0 => 'paid',
                    default => 'trial_14',
                },
            ]);
        }

        if ($this->has('setup_roles') && ! $this->has('create_default_roles')) {
            $this->merge(['create_default_roles' => $this->boolean('setup_roles')]);
        }

        if ($this->has('setup_products') && ! $this->has('seed_sample_catalog')) {
            $this->merge(['seed_sample_catalog' => $this->boolean('setup_products')]);
        }

        if ($this->has('send_welcome') && ! $this->has('send_welcome_message')) {
            $this->merge(['send_welcome_message' => $this->boolean('send_welcome')]);
        }
    }
}
