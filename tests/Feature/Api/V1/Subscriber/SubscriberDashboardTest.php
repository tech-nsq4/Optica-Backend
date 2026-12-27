<?php

use App\Enums\Subscriber\InvoiceType;
use App\Models\Admin\Admin;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function dashboardUser(array $subscriberOverrides = [], array $userOverrides = []): User
{
    $subscriber = Subscriber::factory()->active()->create($subscriberOverrides);
    $branch = Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'فرع العليا',
        'city' => 'الرياض',
        'phone' => '501112233',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    return User::factory()->forSubscriber($subscriber)->create(array_merge([
        'name' => 'عبدالرحمن',
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ], $userOverrides));
}

it('rejects unauthenticated access to the subscriber dashboard', function () {
    $this->getJson('/api/v1/subscriber/dashboard')->assertUnauthorized();
});

it('rejects admin tokens on the subscriber dashboard', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['admin']);

    $this->getJson('/api/v1/subscriber/dashboard')->assertUnauthorized();
});

it('rejects dashboard access when the shop is suspended', function () {
    $user = dashboardUser(['status' => 'suspended']);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/dashboard')
        ->assertForbidden()
        ->assertJsonPath('message', 'This shop account is inactive.');
});

it('returns the subscriber dashboard payload with empty operational metrics', function () {
    $user = dashboardUser([
        'name' => 'نظارات النخبة',
        'status' => 'trial',
        'trial_ends_at' => now()->addDays(3),
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $response = $this->getJson('/api/v1/subscriber/dashboard')
        ->assertOk()
        ->assertJsonPath('message', 'Subscriber dashboard retrieved successfully.')
        ->assertJsonPath('data.greeting.user_name', 'عبدالرحمن')
        ->assertJsonPath('data.greeting.subscriber_name', 'نظارات النخبة')
        ->assertJsonPath('data.greeting.branch_name', 'فرع العليا')
        ->assertJsonPath('data.greeting.sales_today_count', 0)
        ->assertJsonPath('data.kpis.sales_today.amount', 0)
        ->assertJsonPath('data.kpis.sales_today.currency', 'SAR')
        ->assertJsonPath('data.kpis.orders.open', 0)
        ->assertJsonPath('data.kpis.orders.ready', 0)
        ->assertJsonPath('data.kpis.orders.late', 0)
        ->assertJsonPath('data.kpis.appointments_today.total', 0)
        ->assertJsonPath('data.kpis.zatca.pending', 0)
        ->assertJsonPath('data.ready_orders', [])
        ->assertJsonPath('data.appointments_today', [])
        ->assertJsonCount(14, 'data.sales_series')
        ->assertJsonCount(1, 'data.branches')
        ->assertJsonPath('data.branches.0.name', 'فرع العليا')
        ->assertJsonPath('data.branches.0.total_30d', 0)
        ->assertJsonStructure([
            'data' => [
                'greeting' => [
                    'date',
                    'date_label',
                    'user_name',
                    'subscriber_name',
                    'branch_name',
                    'sales_today_count',
                ],
                'kpis' => [
                    'sales_today' => [
                        'amount',
                        'currency',
                        'change_percent',
                        'comparison_label',
                        'same_day_last_week_amount',
                    ],
                    'orders' => [
                        'open',
                        'ready',
                        'late',
                    ],
                    'appointments_today' => [
                        'total',
                        'booked',
                        'done',
                        'noshow',
                    ],
                    'zatca' => [
                        'pending',
                        'failed',
                    ],
                ],
                'sales_series' => [
                    [
                        'date',
                        'total',
                    ],
                ],
                'ready_orders',
                'branches' => [
                    [
                        'id',
                        'name',
                        'total_30d',
                    ],
                ],
                'appointments_today',
                'alerts',
            ],
        ]);

    expect($response->json('data.alerts.0.type'))->toBe('trial');
    expect($response->json('data.sales_series.0.date'))->toBe(now('Asia/Riyadh')->subDays(13)->toDateString());
    expect($response->json('data.sales_series.13.date'))->toBe(now('Asia/Riyadh')->toDateString());
});

it('returns a sales series for supported day windows', function () {
    $user = dashboardUser();

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/dashboard/sales?days=30')
        ->assertOk()
        ->assertJsonPath('data.days', 30)
        ->assertJsonCount(30, 'data.series')
        ->assertJsonPath('data.series.0.total', 0);

    $this->getJson('/api/v1/subscriber/dashboard/sales?days=7')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['days']);
});

it('rejects an invalid branch filter on sales series', function () {
    $user = dashboardUser();

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/dashboard/sales?days=14&branch=999999')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['branch']);
});

it('scopes the dashboard to the branch_id requested by an all-branch user', function () {
    $user = dashboardUser();
    $defaultBranchId = $user->default_branch_id;
    $otherBranch = Branch::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'فرع المدينة',
        'is_active' => true,
    ]);

    Invoice::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $defaultBranchId,
        'type' => InvoiceType::Sale,
        'issued_at' => now(),
        'total' => 10000,
    ]);
    Invoice::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $otherBranch->id,
        'type' => InvoiceType::Sale,
        'issued_at' => now(),
        'total' => 2500,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/dashboard?branch_id='.$otherBranch->id)
        ->assertOk()
        ->assertJsonPath('data.greeting.branch_name', 'فرع المدينة')
        ->assertJsonPath('data.greeting.sales_today_count', 1)
        ->assertJsonPath('data.kpis.sales_today.amount', 2500);

    $this->getJson('/api/v1/subscriber/dashboard?branch_id='.$defaultBranchId)
        ->assertOk()
        ->assertJsonPath('data.greeting.branch_name', 'فرع العليا')
        ->assertJsonPath('data.kpis.sales_today.amount', 10000);

    $this->getJson('/api/v1/subscriber/dashboard')
        ->assertOk()
        ->assertJsonPath('data.greeting.sales_today_count', 2)
        ->assertJsonPath('data.kpis.sales_today.amount', 12500);

    $response = $this->getJson('/api/v1/subscriber/dashboard/sales?days=14&branch_id='.$otherBranch->id)
        ->assertOk()
        ->assertJsonPath('data.branch', $otherBranch->id);

    expect($response->json('data.series.13.total'))->toBe(2500);
});

it('returns not found when notifying an order before the orders module exists', function () {
    $user = dashboardUser();

    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/orders/1/notify')
        ->assertNotFound();
});
