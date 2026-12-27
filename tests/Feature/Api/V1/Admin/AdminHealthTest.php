<?php

use App\Enums\Admin\HealthCheckKey;
use App\Enums\Admin\HealthCheckStatus;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformHealthIncident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to admin health', function () {
    $this->getJson('/api/v1/admin/health')->assertUnauthorized();
    $this->postJson('/api/v1/admin/health/database/run')->assertUnauthorized();
});

it('returns the health report for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    PlatformHealthIncident::factory()->create([
        'occurred_on' => '2025-10-20',
        'severity' => HealthCheckStatus::Danger,
        'title' => 'ZATCA gateway slow for 35 minutes',
        'detail' => 'Queue retried automatically.',
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/health')
        ->assertOk()
        ->assertJsonPath('message', 'Health report retrieved successfully.')
        ->assertJsonPath('data.meta.overall_status', HealthCheckStatus::Warn->value)
        ->assertJsonPath('data.incidents.0.title', 'ZATCA gateway slow for 35 minutes')
        ->assertJsonStructure([
            'data' => [
                'meta' => [
                    'checked_at',
                    'server',
                    'overall_status',
                ],
                'checks' => [
                    [
                        'key',
                        'label',
                        'status',
                        'metric',
                        'detail',
                        'actions',
                    ],
                ],
                'incidents' => [
                    [
                        'id',
                        'occurred_on',
                        'severity',
                        'title',
                        'detail',
                    ],
                ],
            ],
        ]);

    $response = $this->getJson('/api/v1/admin/health')->assertOk();
    $checks = collect($response->json('data.checks'))->keyBy('key');

    expect($checks)->toHaveCount(count(HealthCheckKey::cases()))
        ->and($checks[HealthCheckKey::Application->value]['status'])->toBe(HealthCheckStatus::Ok->value)
        ->and($checks[HealthCheckKey::Database->value]['status'])->toBe(HealthCheckStatus::Ok->value)
        ->and($checks[HealthCheckKey::Queue->value]['status'])->toBe(HealthCheckStatus::Ok->value)
        ->and($checks[HealthCheckKey::Queue->value]['actions'])->toBe(['retry_failed'])
        ->and($checks[HealthCheckKey::Sms->value]['actions'])->toBe(['top_up'])
        ->and($checks[HealthCheckKey::Backup->value]['actions'])->toBe(['run_now']);
});

it('reruns a known health check', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/health/database/run')
        ->assertOk()
        ->assertJsonPath('message', 'Health check completed successfully.')
        ->assertJsonPath('data.check.key', HealthCheckKey::Database->value)
        ->assertJsonPath('data.check.status', HealthCheckStatus::Ok->value)
        ->assertJsonPath('data.action', null);
});

it('retries failed jobs when rerunning the queue check', function () {
    $admin = Admin::factory()->create();

    DB::table('failed_jobs')->insert([
        'uuid' => '11111111-1111-1111-1111-111111111111',
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Jobs\\Example']),
        'exception' => 'Example failure',
        'failed_at' => now(),
    ]);

    Artisan::shouldReceive('call')
        ->once()
        ->with('queue:retry', ['id' => ['11111111-1111-1111-1111-111111111111']])
        ->andReturn(0);

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/health/queue/run')
        ->assertOk()
        ->assertJsonPath('data.check.key', HealthCheckKey::Queue->value)
        ->assertJsonPath('data.action.performed', true)
        ->assertJsonPath('data.action.key', 'retry_failed')
        ->assertJsonPath('data.action.message', 'Retried 1 failed job(s).');
});

it('returns 404 when rerunning an unknown health check', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/health/unknown-check/run')
        ->assertNotFound();
});
