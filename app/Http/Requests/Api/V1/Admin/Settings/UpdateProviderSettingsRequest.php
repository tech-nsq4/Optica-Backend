<?php

namespace App\Http\Requests\Api\V1\Admin\Settings;

use App\Enums\Admin\PaymentEnvironment;
use App\Enums\Admin\PaymentGateway;
use App\Enums\Admin\SmsProvider;
use App\Enums\Admin\WhatsappProvider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProviderSettingsRequest extends FormRequest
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
            'sms_provider' => ['sometimes', Rule::enum(SmsProvider::class)],
            'sms_sender_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'whatsapp_provider' => ['sometimes', Rule::enum(WhatsappProvider::class)],
            'whatsapp_status' => ['sometimes', 'string', Rule::in(['connected', 'disconnected'])],
            'payment_gateway' => ['sometimes', Rule::enum(PaymentGateway::class)],
            'payment_environment' => ['sometimes', Rule::enum(PaymentEnvironment::class)],
            'insurance_provider' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
