<?php

namespace Database\Seeders\Admin;

use App\Enums\Admin\PaymentEnvironment;
use App\Enums\Admin\PaymentGateway;
use App\Enums\Admin\SmsProvider;
use App\Enums\Admin\WhatsappProvider;
use App\Models\Admin\PlatformSetting;
use Illuminate\Database\Seeder;

class PlatformSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            PlatformSetting::KEY_CURRENCY => 'SAR',
            PlatformSetting::KEY_SELLER_NAME => 'شركة نسق لتقنية المعلومات',
            PlatformSetting::KEY_SELLER_VAT_NUMBER => '311000000000003',
            PlatformSetting::KEY_REQUIRE_OWNER_2FA => true,
            PlatformSetting::KEY_REQUIRE_STAFF_2FA => false,
            PlatformSetting::KEY_PASSWORD_MIN_LENGTH => 8,
            PlatformSetting::KEY_LOCKOUT_ATTEMPTS => 5,
            PlatformSetting::KEY_SMS_PROVIDER => SmsProvider::Unifonic->value,
            PlatformSetting::KEY_SMS_SENDER_ID => 'OpticFlow',
            PlatformSetting::KEY_WHATSAPP_PROVIDER => WhatsappProvider::Dialog360->value,
            PlatformSetting::KEY_WHATSAPP_STATUS => 'connected',
            PlatformSetting::KEY_PAYMENT_GATEWAY => PaymentGateway::Moyasar->value,
            PlatformSetting::KEY_PAYMENT_ENVIRONMENT => PaymentEnvironment::Production->value,
            PlatformSetting::KEY_INSURANCE_PROVIDER => null,
        ];

        foreach ($defaults as $key => $value) {
            PlatformSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }
    }
}
