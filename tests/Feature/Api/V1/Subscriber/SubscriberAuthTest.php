<?php

use App\Models\Admin\Admin;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('requires phone and password for subscriber login', function () {
    $this->postJson('/api/v1/subscriber/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone', 'password']);
});

it('rejects invalid subscriber credentials with a generic validation error', function () {
    $subscriber = Subscriber::factory()->active()->create(['slug' => 'noor-vision']);
    User::factory()->forSubscriber($subscriber)->create([
        'phone' => '501112233',
        'password' => 'password',
    ]);

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '501112233',
        'password' => 'wrong-password',
        'slug' => 'noor-vision',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);
});

it('rejects inactive subscriber users', function () {
    $subscriber = Subscriber::factory()->active()->create(['slug' => 'noor-vision']);
    User::factory()->forSubscriber($subscriber)->inactive()->create([
        'phone' => '501112233',
        'password' => 'password',
    ]);

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '501112233',
        'password' => 'password',
        'slug' => 'noor-vision',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);
});

it('rejects login when the shop is suspended', function () {
    $subscriber = Subscriber::factory()->suspended()->create(['slug' => 'noor-vision']);
    User::factory()->forSubscriber($subscriber)->create([
        'phone' => '501112233',
        'password' => 'password',
    ]);

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '501112233',
        'password' => 'password',
        'slug' => 'noor-vision',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);
});

it('logs in a subscriber user with phone and password', function () {
    $subscriber = Subscriber::factory()->active()->create([
        'name' => 'Noor Vision',
        'slug' => 'noor-vision',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'Ahmed',
        'phone' => '501112233',
        'password' => 'password',
        'must_change_password' => false,
    ]);

    $response = $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '501112233',
        'password' => 'password',
        'slug' => 'noor-vision',
        'remember' => true,
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'Logged in successfully.')
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.must_change_password', false)
        ->assertJsonPath('data.user.phone', '501112233')
        ->assertJsonPath('data.user.subscriber.slug', 'noor-vision')
        ->assertJsonStructure([
            'data' => [
                'token',
                'token_type',
                'expires_at',
                'must_change_password',
                'user' => [
                    'id',
                    'name',
                    'phone',
                    'subscriber' => [
                        'id',
                        'name',
                        'slug',
                        'status',
                    ],
                ],
            ],
        ]);

    expect($response->json('data.token'))->not->toBeEmpty();
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('requires slug when the same phone exists in multiple shops', function () {
    $first = Subscriber::factory()->active()->create(['slug' => 'shop-one']);
    $second = Subscriber::factory()->active()->create(['slug' => 'shop-two']);

    User::factory()->forSubscriber($first)->create([
        'phone' => '509998877',
        'password' => 'password',
    ]);
    User::factory()->forSubscriber($second)->create([
        'phone' => '509998877',
        'password' => 'password',
    ]);

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '509998877',
        'password' => 'password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '509998877',
        'password' => 'password',
        'slug' => 'shop-two',
    ])
        ->assertOk()
        ->assertJsonPath('data.user.subscriber.slug', 'shop-two');
});

it('returns the authenticated subscriber profile with role and permissions', function () {
    $subscriber = Subscriber::factory()->active()->create([
        'slug' => 'noor-vision',
        'owner_phone' => '501112233',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'phone' => '501112233',
        'title' => 'Owner',
    ]);

    app(RoleService::class)->ensureUserAccess($user);
    $user->refresh();

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.subscriber.slug', 'noor-vision')
        ->assertJsonPath('data.user.role.key', 'owner')
        ->assertJsonPath('data.user.role.is_owner', true)
        ->assertJsonPath('data.user.permissions.0', '*')
        ->assertJsonStructure([
            'data' => [
                'user' => [
                    'role' => ['id', 'key', 'name', 'is_owner', 'permissions', 'limits'],
                    'permissions',
                ],
            ],
        ]);
});

it('logs out the current subscriber token', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $user = User::factory()->forSubscriber($subscriber)->create();
    $token = $user->createToken('subscriber-api', ['subscriber'])->plainTextToken;

    expect($user->tokens()->count())->toBe(1);

    $this->withToken($token)
        ->postJson('/api/v1/subscriber/auth/logout')
        ->assertOk()
        ->assertJsonPath('message', 'Logged out successfully.');

    expect($user->tokens()->count())->toBe(0);

    auth()->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/subscriber/auth/me')
        ->assertUnauthorized();
});

it('rejects admin tokens on subscriber endpoints', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/subscriber/auth/me')
        ->assertUnauthorized();
});

it('rejects subscriber tokens on admin endpoints', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $user = User::factory()->forSubscriber($subscriber)->create();
    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/admin/auth/me')
        ->assertUnauthorized();
});

it('rejects unauthenticated access to subscriber me', function () {
    $this->getJson('/api/v1/subscriber/auth/me')->assertUnauthorized();
});

it('completes password reset via otp verify and reset token', function () {
    $subscriber = Subscriber::factory()->active()->create(['slug' => 'noor-vision']);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'phone' => '501112233',
        'password' => 'password',
        'must_change_password' => true,
    ]);

    $this->postJson('/api/v1/subscriber/auth/password/otp', [
        'phone' => '501112233',
        'slug' => 'noor-vision',
    ])
        ->assertOk()
        ->assertJsonPath('data.sent', true);

    $verify = $this->postJson('/api/v1/subscriber/auth/password/verify', [
        'phone' => '501112233',
        'slug' => 'noor-vision',
        'code' => '000000',
    ])->assertOk();

    $resetToken = $verify->json('data.reset_token');
    expect($resetToken)->toHaveLength(64);

    $this->postJson('/api/v1/subscriber/auth/password/reset', [
        'token' => $resetToken,
        'password' => 'newpass12',
        'password_confirmation' => 'newpass12',
    ])
        ->assertOk()
        ->assertJsonPath('message', 'Password updated successfully.');

    expect(Hash::check('newpass12', $user->fresh()->password))->toBeTrue();
    expect($user->fresh()->must_change_password)->toBeFalse();
    expect($user->tokens()->count())->toBe(0);

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '501112233',
        'password' => 'newpass12',
        'slug' => 'noor-vision',
    ])->assertOk();
});

it('rejects an invalid otp code', function () {
    $subscriber = Subscriber::factory()->active()->create(['slug' => 'noor-vision']);
    User::factory()->forSubscriber($subscriber)->create([
        'phone' => '501112233',
    ]);

    $this->postJson('/api/v1/subscriber/auth/password/otp', [
        'phone' => '501112233',
        'slug' => 'noor-vision',
    ])->assertOk();

    $this->postJson('/api/v1/subscriber/auth/password/verify', [
        'phone' => '501112233',
        'slug' => 'noor-vision',
        'code' => '123456',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
});

it('does not reveal whether an unknown phone is registered during otp request', function () {
    $this->postJson('/api/v1/subscriber/auth/password/otp', [
        'phone' => '599999999',
        'slug' => 'missing-shop',
    ])
        ->assertOk()
        ->assertJsonPath('data.sent', true);
});

it('locks login after five failed attempts for the same phone', function () {
    $subscriber = Subscriber::factory()->active()->create(['slug' => 'noor-vision']);
    User::factory()->forSubscriber($subscriber)->create([
        'phone' => '501112233',
        'password' => 'password',
    ]);

    RateLimiter::clear('subscriber-login:501112233');

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/subscriber/auth/login', [
            'phone' => '501112233',
            'password' => 'wrong-password',
            'slug' => 'noor-vision',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '501112233',
        'password' => 'password',
        'slug' => 'noor-vision',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);
});
