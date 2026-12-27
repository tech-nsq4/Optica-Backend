<?php

use App\Enums\Admin\PaymentGateway;
use App\Enums\Admin\SmsProvider;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Admin\PlatformSetting;
use App\Models\Shared\VatRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to admin settings', function () {
    $this->getJson('/api/v1/admin/settings')->assertUnauthorized();
    $this->putJson('/api/v1/admin/settings/general', [])->assertUnauthorized();
    $this->putJson('/api/v1/admin/settings/providers', [])->assertUnauthorized();
});

it('returns default settings for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    VatRate::factory()->create([
        'rate' => 15.00,
        'effective_from' => '2020-07-01',
    ]);
    PlatformSetting::query()->create([
        'key' => PlatformSetting::KEY_SELLER_NAME,
        'value' => 'شركة نسق لتقنية المعلومات',
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/settings')
        ->assertOk()
        ->assertJsonPath('message', 'Settings retrieved successfully.')
        ->assertJsonPath('data.settings.general.vat.rate', 15)
        ->assertJsonPath('data.settings.general.vat.effective_from', '2020-07-01')
        ->assertJsonPath('data.settings.general.currency', 'SAR')
        ->assertJsonPath('data.settings.general.seller_name', 'شركة نسق لتقنية المعلومات')
        ->assertJsonPath('data.settings.providers.sms.provider', SmsProvider::Unifonic->value);
});

it('updates general settings and records a historical vat rate', function () {
    $admin = Admin::factory()->create();
    VatRate::factory()->create([
        'rate' => 15.00,
        'effective_from' => '2020-07-01',
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->putJson('/api/v1/admin/settings/general', [
        'vat_rate' => 15,
        'vat_effective_from' => '2020-07-01',
        'seller_name' => 'شركة نسق لتقنية المعلومات',
        'seller_vat_number' => '311000000000003',
        'require_owner_2fa' => true,
        'require_staff_2fa' => false,
        'password_min_length' => 10,
        'lockout_attempts' => 5,
    ])
        ->assertOk()
        ->assertJsonPath('data.settings.general.seller_name', 'شركة نسق لتقنية المعلومات')
        ->assertJsonPath('data.settings.general.password_min_length', 10)
        ->assertJsonPath('data.settings.general.vat.rate', 15);

    $this->assertDatabaseHas('platform_settings', [
        'key' => PlatformSetting::KEY_PASSWORD_MIN_LENGTH,
    ]);

    expect(VatRate::query()->count())->toBe(1)
        ->and(PlatformAuditLog::query()->where('action', 'admin.settings.general_updated')->exists())->toBeTrue();

    $this->putJson('/api/v1/admin/settings/general', [
        'vat_rate' => 10,
        'vat_effective_from' => '2027-01-01',
        'seller_name' => 'شركة نسق لتقنية المعلومات',
        'seller_vat_number' => '311000000000003',
        'require_owner_2fa' => true,
        'require_staff_2fa' => true,
        'password_min_length' => 10,
        'lockout_attempts' => 3,
    ])->assertOk();

    expect(VatRate::query()->count())->toBe(2)
        ->and(VatRate::query()->whereDate('effective_from', '2027-01-01')->value('rate'))->toBe('10.00');
});

it('updates provider selections without exposing secrets', function () {
    config([
        'services.sms.api_key' => 'secret-key-3f9a',
        'services.whatsapp.api_key' => 'wa-key-abcd',
        'services.payment.secret_key' => 'pay-key-9999',
    ]);

    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->putJson('/api/v1/admin/settings/providers', [
        'sms_provider' => SmsProvider::Taqnyat->value,
        'sms_sender_id' => 'OpticFlow',
        'whatsapp_provider' => 'twilio',
        'whatsapp_status' => 'connected',
        'payment_gateway' => PaymentGateway::Tap->value,
        'payment_environment' => 'sandbox',
        'insurance_provider' => null,
    ])
        ->assertOk()
        ->assertJsonPath('data.settings.providers.sms.provider', SmsProvider::Taqnyat->value)
        ->assertJsonPath('data.settings.providers.sms.sender_id', 'OpticFlow')
        ->assertJsonPath('data.settings.providers.sms.api_key_hint', '••••3f9a')
        ->assertJsonPath('data.settings.providers.whatsapp.provider', 'twilio')
        ->assertJsonPath('data.settings.providers.payment.gateway', PaymentGateway::Tap->value)
        ->assertJsonPath('data.settings.providers.payment.environment', 'sandbox');

    expect(PlatformAuditLog::query()->where('action', 'admin.settings.providers_updated')->exists())->toBeTrue();
});

it('validates general settings payload', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->putJson('/api/v1/admin/settings/general', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'vat_rate',
            'vat_effective_from',
            'seller_name',
            'seller_vat_number',
            'password_min_length',
            'lockout_attempts',
        ]);
});
