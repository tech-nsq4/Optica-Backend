<?php

namespace App\Models\Admin;

use Database\Factories\Admin\PlatformSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'key',
    'value',
])]
class PlatformSetting extends Model
{
    /** @use HasFactory<PlatformSettingFactory> */
    use HasFactory;

    public const KEY_SELLER_NAME = 'seller_name';

    public const KEY_SELLER_VAT_NUMBER = 'seller_vat_number';

    public const KEY_CURRENCY = 'currency';

    public const KEY_REQUIRE_OWNER_2FA = 'require_owner_2fa';

    public const KEY_REQUIRE_STAFF_2FA = 'require_staff_2fa';

    public const KEY_PASSWORD_MIN_LENGTH = 'password_min_length';

    public const KEY_LOCKOUT_ATTEMPTS = 'lockout_attempts';

    public const KEY_SMS_PROVIDER = 'sms_provider';

    public const KEY_SMS_SENDER_ID = 'sms_sender_id';

    public const KEY_WHATSAPP_PROVIDER = 'whatsapp_provider';

    public const KEY_WHATSAPP_STATUS = 'whatsapp_status';

    public const KEY_PAYMENT_GATEWAY = 'payment_gateway';

    public const KEY_PAYMENT_ENVIRONMENT = 'payment_environment';

    public const KEY_INSURANCE_PROVIDER = 'insurance_provider';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    protected static function newFactory(): PlatformSettingFactory
    {
        return PlatformSettingFactory::new();
    }
}
