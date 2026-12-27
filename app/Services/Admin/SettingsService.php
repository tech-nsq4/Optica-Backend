<?php

namespace App\Services\Admin;

use App\Enums\Admin\PaymentEnvironment;
use App\Enums\Admin\PaymentGateway;
use App\Enums\Admin\SmsProvider;
use App\Enums\Admin\WhatsappProvider;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Admin\PlatformSetting;
use App\Models\Shared\Insurer;
use App\Models\Shared\VatRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SettingsService
{
    /**
     * @return array<string, mixed>
     */
    public function show(): array
    {
        return [
            'general' => $this->generalPayload(),
            'providers' => $this->providersPayload(),
            'reference' => [
                'insurers_count' => Insurer::query()->count(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateGeneral(
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return DB::transaction(function () use ($data, $admin, $ipAddress, $userAgent): array {
            $this->putSetting(PlatformSetting::KEY_SELLER_NAME, $data['seller_name'] ?? null);
            $this->putSetting(PlatformSetting::KEY_SELLER_VAT_NUMBER, $data['seller_vat_number'] ?? null);
            $this->putSetting(PlatformSetting::KEY_REQUIRE_OWNER_2FA, (bool) ($data['require_owner_2fa'] ?? false));
            $this->putSetting(PlatformSetting::KEY_REQUIRE_STAFF_2FA, (bool) ($data['require_staff_2fa'] ?? false));
            $this->putSetting(PlatformSetting::KEY_PASSWORD_MIN_LENGTH, (int) ($data['password_min_length'] ?? 8));
            $this->putSetting(PlatformSetting::KEY_LOCKOUT_ATTEMPTS, (int) ($data['lockout_attempts'] ?? 5));
            $this->putSetting(PlatformSetting::KEY_CURRENCY, 'SAR');

            if (array_key_exists('vat_rate', $data) && array_key_exists('vat_effective_from', $data)) {
                $this->syncVatRate(
                    (float) $data['vat_rate'],
                    (string) $data['vat_effective_from'],
                    $admin,
                );
            }

            $this->audit($admin, 'admin.settings.general_updated', $ipAddress, $userAgent, [
                'keys' => array_keys($data),
            ]);

            return $this->show();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateProviders(
        array $data,
        Admin $admin,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return DB::transaction(function () use ($data, $admin, $ipAddress, $userAgent): array {
            if (array_key_exists('sms_provider', $data)) {
                $this->putSetting(PlatformSetting::KEY_SMS_PROVIDER, $data['sms_provider']);
            }

            if (array_key_exists('sms_sender_id', $data)) {
                $this->putSetting(PlatformSetting::KEY_SMS_SENDER_ID, $data['sms_sender_id']);
            }

            if (array_key_exists('whatsapp_provider', $data)) {
                $this->putSetting(PlatformSetting::KEY_WHATSAPP_PROVIDER, $data['whatsapp_provider']);
            }

            if (array_key_exists('whatsapp_status', $data)) {
                $this->putSetting(PlatformSetting::KEY_WHATSAPP_STATUS, $data['whatsapp_status']);
            }

            if (array_key_exists('payment_gateway', $data)) {
                $this->putSetting(PlatformSetting::KEY_PAYMENT_GATEWAY, $data['payment_gateway']);
            }

            if (array_key_exists('payment_environment', $data)) {
                $this->putSetting(PlatformSetting::KEY_PAYMENT_ENVIRONMENT, $data['payment_environment']);
            }

            if (array_key_exists('insurance_provider', $data)) {
                $this->putSetting(PlatformSetting::KEY_INSURANCE_PROVIDER, $data['insurance_provider']);
            }

            $this->audit($admin, 'admin.settings.providers_updated', $ipAddress, $userAgent, [
                'keys' => array_keys($data),
            ]);

            return $this->show();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function generalPayload(): array
    {
        $vat = VatRate::query()->effectiveOn()->first();

        return [
            'vat' => [
                'rate' => $vat ? (float) $vat->rate : null,
                'effective_from' => $vat?->effective_from?->toDateString(),
            ],
            'currency' => (string) ($this->getSetting(PlatformSetting::KEY_CURRENCY) ?? 'SAR'),
            'currency_label' => 'ريال سعودي SAR',
            'seller_name' => $this->getSetting(PlatformSetting::KEY_SELLER_NAME),
            'seller_vat_number' => $this->getSetting(PlatformSetting::KEY_SELLER_VAT_NUMBER),
            'require_owner_2fa' => (bool) ($this->getSetting(PlatformSetting::KEY_REQUIRE_OWNER_2FA) ?? false),
            'require_staff_2fa' => (bool) ($this->getSetting(PlatformSetting::KEY_REQUIRE_STAFF_2FA) ?? false),
            'password_min_length' => (int) ($this->getSetting(PlatformSetting::KEY_PASSWORD_MIN_LENGTH) ?? 8),
            'lockout_attempts' => (int) ($this->getSetting(PlatformSetting::KEY_LOCKOUT_ATTEMPTS) ?? 5),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function providersPayload(): array
    {
        $smsProvider = $this->getSetting(PlatformSetting::KEY_SMS_PROVIDER) ?? SmsProvider::Unifonic->value;
        $whatsappProvider = $this->getSetting(PlatformSetting::KEY_WHATSAPP_PROVIDER) ?? WhatsappProvider::Dialog360->value;
        $paymentGateway = $this->getSetting(PlatformSetting::KEY_PAYMENT_GATEWAY) ?? PaymentGateway::Moyasar->value;
        $paymentEnvironment = $this->getSetting(PlatformSetting::KEY_PAYMENT_ENVIRONMENT) ?? PaymentEnvironment::Production->value;

        return [
            'sms' => [
                'provider' => $smsProvider,
                'sender_id' => $this->getSetting(PlatformSetting::KEY_SMS_SENDER_ID),
                'api_key_hint' => $this->secretHint((string) config('services.sms.api_key')),
            ],
            'whatsapp' => [
                'provider' => $whatsappProvider,
                'status' => $this->getSetting(PlatformSetting::KEY_WHATSAPP_STATUS) ?? 'disconnected',
                'api_key_hint' => $this->secretHint((string) config('services.whatsapp.api_key')),
            ],
            'payment' => [
                'gateway' => $paymentGateway,
                'environment' => $paymentEnvironment,
                'secret_hint' => $this->secretHint((string) config('services.payment.secret_key')),
            ],
            'insurance' => [
                'provider' => $this->getSetting(PlatformSetting::KEY_INSURANCE_PROVIDER),
            ],
        ];
    }

    private function syncVatRate(float $rate, string $effectiveFrom, Admin $admin): void
    {
        $existing = VatRate::query()
            ->whereDate('effective_from', $effectiveFrom)
            ->first();

        if ($existing !== null) {
            $existing->update([
                'rate' => $rate,
                'created_by_admin_id' => $admin->id,
            ]);

            return;
        }

        $current = VatRate::query()->effectiveOn($effectiveFrom)->first();

        if ($current !== null && (float) $current->rate === $rate) {
            return;
        }

        VatRate::query()->create([
            'rate' => $rate,
            'effective_from' => $effectiveFrom,
            'created_by_admin_id' => $admin->id,
        ]);
    }

    private function putSetting(string $key, mixed $value): void
    {
        PlatformSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );
    }

    private function getSetting(string $key): mixed
    {
        $setting = PlatformSetting::query()->where('key', $key)->first();

        return $setting?->value;
    }

    private function secretHint(?string $secret): ?string
    {
        if (! filled($secret)) {
            return null;
        }

        $secret = (string) $secret;
        $suffix = Str::substr($secret, -4);

        return '••••'.$suffix;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function audit(
        Admin $admin,
        string $action,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?array $meta = null,
    ): void {
        PlatformAuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
