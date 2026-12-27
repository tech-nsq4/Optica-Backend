<?php

use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('requires email and password for admin login', function () {
    $this->postJson('/api/v1/admin/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

it('rejects invalid admin credentials with a generic validation error', function () {
    Admin::factory()->create([
        'email' => 'admin@example.com',
    ]);

    $this->postJson('/api/v1/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'wrong-password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    expect(PlatformAuditLog::query()->where('action', 'admin.login_failed')->exists())->toBeTrue();
});

it('rejects inactive admin accounts', function () {
    Admin::factory()->inactive()->create([
        'email' => 'inactive@example.com',
        'password' => 'password',
    ]);

    $this->postJson('/api/v1/admin/auth/login', [
        'email' => 'inactive@example.com',
        'password' => 'password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('returns a two-factor challenge after valid email and password', function () {
    Admin::factory()->create([
        'email' => 'admin@example.com',
        'password' => 'password',
    ]);

    $this->postJson('/api/v1/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('message', 'Two-factor authentication required.')
        ->assertJsonPath('data.requires_two_factor', true)
        ->assertJsonStructure([
            'data' => [
                'requires_two_factor',
                'challenge_token',
                'expires_at',
            ],
        ])
        ->assertJsonMissingPath('data.token');

    expect(PlatformAuditLog::query()->where('action', 'admin.login_challenge_issued')->exists())->toBeTrue();
});

it('completes login with the fixed two-factor code 000000', function () {
    $admin = Admin::factory()->create([
        'email' => 'admin@example.com',
        'password' => 'password',
    ]);

    $challenge = $this->postJson('/api/v1/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])->assertOk();

    $challengeToken = $challenge->json('data.challenge_token');

    $response = $this->postJson('/api/v1/admin/auth/two-factor', [
        'challenge_token' => $challengeToken,
        'code' => '000000',
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'Logged in successfully.')
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.admin.email', 'admin@example.com')
        ->assertJsonStructure([
            'data' => [
                'token',
                'token_type',
                'expires_at',
                'admin' => [
                    'id',
                    'name',
                    'email',
                    'role',
                    'is_active',
                ],
            ],
        ]);

    expect($response->json('data.token'))->not->toBeEmpty();
    expect($admin->fresh()->last_login_at)->not->toBeNull();
    expect(PlatformAuditLog::query()->where('action', 'admin.login_succeeded')->exists())->toBeTrue();
});

it('rejects an invalid two-factor code', function () {
    Admin::factory()->create([
        'email' => 'admin@example.com',
        'password' => 'password',
    ]);

    $challengeToken = $this->postJson('/api/v1/admin/auth/login', [
        'email' => 'admin@example.com',
        'password' => 'password',
    ])->json('data.challenge_token');

    $this->postJson('/api/v1/admin/auth/two-factor', [
        'challenge_token' => $challengeToken,
        'code' => '123456',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);

    expect(PlatformAuditLog::query()->where('action', 'admin.two_factor_failed')->exists())->toBeTrue();
});

it('rejects an expired or unknown challenge token', function () {
    $this->postJson('/api/v1/admin/auth/two-factor', [
        'challenge_token' => str_repeat('a', 64),
        'code' => '000000',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['challenge_token']);
});

it('returns the authenticated admin profile', function () {
    $admin = Admin::factory()->create();

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/auth/me')
        ->assertOk()
        ->assertJsonPath('data.admin.id', $admin->id)
        ->assertJsonPath('data.admin.email', $admin->email);
});

it('logs out the current admin token', function () {
    $admin = Admin::factory()->create();
    $token = $admin->createToken('admin-api', ['admin'])->plainTextToken;

    expect($admin->tokens()->count())->toBe(1);

    $this->withToken($token)
        ->postJson('/api/v1/admin/auth/logout')
        ->assertOk()
        ->assertJsonPath('message', 'Logged out successfully.');

    expect($admin->tokens()->count())->toBe(0);

    auth()->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/auth/me')
        ->assertUnauthorized();
});

it('rejects unauthenticated access to admin me', function () {
    $this->getJson('/api/v1/admin/auth/me')->assertUnauthorized();
});
