<?php

use App\Models\Shared\Plan;
use App\Models\Shared\VatRate;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, subscriber: Subscriber, branch: Branch}
 */
function settingsContext(): array
{
    $subscriber = Subscriber::factory()->active()->create([
        'name' => 'نظارات النخبة',
        'name_en' => 'Al-Nukhba Optics',
        'slug' => 'alnukhba',
        'vat_number' => '310123456700003',
        'cr_number' => '1010789456',
    ]);

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
        'zatca_status' => 'not_linked',
    ]);

    $plan = Plan::factory()->create([
        'name_ar' => 'احترافية',
        'branch_limit' => 5,
        'sms_quota' => 1840,
        'price' => 29900,
    ]);

    Subscription::query()->create([
        'subscriber_id' => $subscriber->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'monthly_amount' => 89700,
        'branch_count' => 3,
        'discount_pct' => 0,
        'billing_period' => 'monthly',
        'start_mode' => 'paid',
        'starts_at' => now()->subMonth(),
        'renews_at' => now()->addDays(10),
    ]);

    VatRate::factory()->create([
        'rate' => 15,
        'effective_from' => now()->subYear()->toDateString(),
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'subscriber', 'branch');
}

it('reads organization branding sales messages and branches tabs', function () {
    settingsContext();

    $this->getJson('/api/v1/subscriber/settings/organization')
        ->assertOk()
        ->assertJsonPath('data.organization.name', 'نظارات النخبة')
        ->assertJsonPath('data.organization.vat_number', '310123456700003');

    $this->getJson('/api/v1/subscriber/settings/branding')
        ->assertOk()
        ->assertJsonPath('data.branding.slug', 'alnukhba')
        ->assertJsonPath('data.branding.booking_url', 'https://alnukhba.opticflow.sa');

    $this->getJson('/api/v1/subscriber/settings/sales')
        ->assertOk()
        ->assertJsonPath('data.sales.vat_rate', 15)
        ->assertJsonPath('data.sales.max_cashier_discount_pct', 10)
        ->assertJsonPath('data.sales.vat_rate_readonly', true);

    $this->getJson('/api/v1/subscriber/settings/messages')
        ->assertOk()
        ->assertJsonPath('data.messages.templates.order_ready.enabled', true)
        ->assertJsonPath('data.messages.sms_quota', 1840);

    $this->getJson('/api/v1/subscriber/settings/branches')
        ->assertOk()
        ->assertJsonPath('data.usage.used', 1)
        ->assertJsonPath('data.usage.limit', 5)
        ->assertJsonCount(1, 'data.branches');
});

it('updates organization sales branding and messages', function () {
    settingsContext();

    $this->putJson('/api/v1/subscriber/settings/organization', [
        'name' => 'نظارات النخبة المحدودة',
        'name_en' => 'Al-Nukhba Optics LLC',
        'vat_number' => '310123456700003',
        'cr_number' => '1010789456',
        'activity' => 'تجارة النظارات والعدسات الطبية',
        'moh_license' => 'OPT-9988',
    ])
        ->assertOk()
        ->assertJsonPath('data.organization.name', 'نظارات النخبة المحدودة')
        ->assertJsonPath('data.organization.moh_license', 'OPT-9988');

    $this->putJson('/api/v1/subscriber/settings/sales', [
        'prices_include_vat' => true,
        'max_cashier_discount_pct' => 15,
        'default_deposit_pct' => 40,
        'frame_return_days' => 14,
        'auto_print_receipt' => false,
    ])
        ->assertOk()
        ->assertJsonPath('data.sales.prices_include_vat', true)
        ->assertJsonPath('data.sales.max_cashier_discount_pct', 15)
        ->assertJsonPath('data.sales.auto_print_receipt', false);

    $this->putJson('/api/v1/subscriber/settings/branding', [
        'brand_color' => '#1F4E8C',
        'slug' => 'nukhba-optics',
    ])
        ->assertOk()
        ->assertJsonPath('data.branding.brand_color', '#1F4E8C')
        ->assertJsonPath('data.branding.slug', 'nukhba-optics');

    $this->putJson('/api/v1/subscriber/settings/messages', [
        'annual_exam_reminder' => [
            'enabled' => true,
            'template' => 'تذكير فحص {الاسم}',
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.messages.templates.annual_exam_reminder.enabled', true)
        ->assertJsonPath('data.messages.templates.annual_exam_reminder.template', 'تذكير فحص {الاسم}');
});

it('rejects weak brand colors and invalid vat', function () {
    settingsContext();

    $this->putJson('/api/v1/subscriber/settings/branding', [
        'brand_color' => '#FFFFFF',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['brand_color']);

    $this->putJson('/api/v1/subscriber/settings/organization', [
        'name' => 'محل',
        'vat_number' => '123',
        'cr_number' => '1010789456',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['vat_number']);
});

it('uploads and removes a logo', function () {
    Storage::fake('public');
    settingsContext();

    $file = UploadedFile::fake()->image('logo.png', 512, 512);

    $response = $this->post('/api/v1/subscriber/settings/logo', [
        'logo' => $file,
    ], [
        'Accept' => 'application/json',
    ])->assertOk();

    $logoPath = $response->json('data.branding.logo_path');
    expect($logoPath)->toBeString()->toContain('logo.png');
    Storage::disk('public')->assertExists($logoPath);

    $this->putJson('/api/v1/subscriber/settings/branding', [
        'remove_logo' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.branding.logo_path', null);
});

it('requires confirm when vat changes after zatca link', function () {
    $ctx = settingsContext();
    $ctx['branch']->update(['zatca_status' => 'production']);

    $this->putJson('/api/v1/subscriber/settings/organization', [
        'name' => 'نظارات النخبة',
        'vat_number' => '399999999999993',
        'cr_number' => '1010789456',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['confirm_vat_change']);

    $this->putJson('/api/v1/subscriber/settings/organization', [
        'name' => 'نظارات النخبة',
        'vat_number' => '399999999999993',
        'cr_number' => '1010789456',
        'confirm_vat_change' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.organization.vat_number', '399999999999993')
        ->assertJsonPath('data.zatca_relink_required', true);
});
