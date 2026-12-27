<?php

use App\Models\Admin\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to the admin dashboard', function () {
    $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
});

it('returns the admin dashboard payload for an authenticated admin', function () {
    $admin = Admin::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/dashboard')
        ->assertOk()
        ->assertJsonPath('message', 'Admin dashboard retrieved successfully.')
        ->assertJsonPath('data.summary.subscribers_count', 0)
        ->assertJsonPath('data.summary.branches_count', 0)
        ->assertJsonPath('data.summary.users_count', 0)
        ->assertJsonPath('data.kpis.mrr.amount', 0)
        ->assertJsonPath('data.kpis.mrr.currency', 'SAR')
        ->assertJsonPath('data.kpis.paid_subscribers.count', 0)
        ->assertJsonPath('data.kpis.overdue.amount', 0)
        ->assertJsonCount(6, 'data.mrr_series')
        ->assertJsonPath('data.attention', [])
        ->assertJsonPath('data.recent_subscribers', [])
        ->assertJsonStructure([
            'data' => [
                'summary' => [
                    'date',
                    'subscribers_count',
                    'branches_count',
                    'users_count',
                ],
                'kpis' => [
                    'mrr' => [
                        'amount',
                        'currency',
                        'change_percent',
                        'comparison_label',
                    ],
                    'paid_subscribers' => [
                        'count',
                        'trial_count',
                    ],
                    'subscriber_invoices_this_month' => [
                        'count',
                        'zatca_acceptance_percent',
                    ],
                    'overdue' => [
                        'amount',
                        'subscribers_count',
                        'oldest_days',
                    ],
                ],
                'mrr_series' => [
                    [
                        'month',
                        'label',
                        'amount',
                    ],
                ],
                'attention',
                'recent_subscribers',
                'health' => [
                    [
                        'key',
                        'label',
                        'status',
                        'detail',
                    ],
                ],
            ],
        ]);
});

it('reports healthy database and queue checks', function () {
    $admin = Admin::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $response = $this->getJson('/api/v1/admin/dashboard')->assertOk();

    $health = collect($response->json('data.health'))->keyBy('key');

    expect($health['database']['status'])->toBe('ok')
        ->and($health['queue']['status'])->toBe('ok')
        ->and($health['queue']['detail'])->toContain('failed today');
});
