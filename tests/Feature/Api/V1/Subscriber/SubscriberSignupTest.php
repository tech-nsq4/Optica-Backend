<?php

use App\Enums\Shared\SubscriberStatus;
use App\Models\Shared\City;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function seedSignupPlan(): Plan
{
    return Plan::factory()->create([
        'name' => 'Basic',
        'slug' => 'basic',
        'is_public' => true,
        'is_active' => true,
        'sort' => 1,
    ]);
}

function completeSignupAccount(array $overrides = []): string
{
    $payload = array_merge([
        'name' => 'أحمد العتيبي',
        'phone' => '501234567',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ], $overrides);

    $start = test()->postJson('/api/v1/subscriber/auth/signup/account', $payload)
        ->assertOk()
        ->assertJsonPath('data.sent', true);

    $challengeToken = $start->json('data.challenge_token');

    $verify = test()->postJson('/api/v1/subscriber/auth/signup/account', [
        'challenge_token' => $challengeToken,
        'code' => '000000',
    ])->assertOk();

    return (string) $verify->json('data.signup_token');
}

it('requires account fields to start signup', function () {
    $this->postJson('/api/v1/subscriber/auth/signup/account', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'phone', 'password']);
});

it('rejects an invalid signup otp code', function () {
    $start = $this->postJson('/api/v1/subscriber/auth/signup/account', [
        'name' => 'أحمد العتيبي',
        'phone' => '501234567',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertOk();

    $this->postJson('/api/v1/subscriber/auth/signup/account', [
        'challenge_token' => $start->json('data.challenge_token'),
        'code' => '123456',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
});

it('reports slug availability and reserved slugs', function () {
    seedSignupPlan();
    Subscriber::factory()->create(['slug' => 'taken-shop']);

    $this->getJson('/api/v1/subscriber/auth/signup/slug-available?slug=fresh-shop')
        ->assertOk()
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.slug', 'fresh-shop');

    $this->getJson('/api/v1/subscriber/auth/signup/slug-available?slug=taken-shop')
        ->assertOk()
        ->assertJsonPath('data.available', false);

    $this->getJson('/api/v1/subscriber/auth/signup/slug-available?slug=admin')
        ->assertOk()
        ->assertJsonPath('data.available', false);
});

it('requires organization before completing branch signup', function () {
    seedSignupPlan();
    $signupToken = completeSignupAccount();

    $this->postJson('/api/v1/subscriber/auth/signup/branch', [
        'signup_token' => $signupToken,
        'name' => 'الفرع الرئيسي',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['signup_token']);
});

it('completes the signup wizard and returns an authenticated session', function () {
    seedSignupPlan();
    $city = City::factory()->create(['name_ar' => 'الرياض']);
    $signupToken = completeSignupAccount();

    $this->postJson('/api/v1/subscriber/auth/signup/organization', [
        'signup_token' => $signupToken,
        'name' => 'نظارات النخبة',
        'slug' => 'alnukhba',
        'vat_number' => '300000000000003',
        'cr_number' => '1010123456',
        'city_id' => $city->id,
        'branch_count' => 2,
        'deals_with_insurance' => true,
        'accept_terms' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.organization.slug', 'alnukhba')
        ->assertJsonPath('data.organization.cr_number', '1010123456');

    $response = $this->postJson('/api/v1/subscriber/auth/signup/branch', [
        'signup_token' => $signupToken,
        'name' => 'فرع العليا',
        'phone' => '501234567',
        'building_no' => '1234',
        'street' => 'طريق الملك فهد',
        'district' => 'العليا',
        'city' => 'الرياض',
        'postal_code' => '12211',
        'additional_no' => '5678',
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'Shop account created successfully.')
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.must_change_password', false)
        ->assertJsonPath('data.user.phone', '501234567')
        ->assertJsonPath('data.subscriber.slug', 'alnukhba')
        ->assertJsonPath('data.subscriber.status', SubscriberStatus::Trial->value)
        ->assertJsonStructure([
            'data' => [
                'token',
                'user' => ['id', 'name', 'phone', 'subscriber'],
                'subscriber' => ['id', 'name', 'slug', 'status', 'trial_ends_at'],
            ],
        ]);

    $subscriber = Subscriber::query()->where('slug', 'alnukhba')->first();

    expect($subscriber)->not->toBeNull();
    expect($subscriber->status)->toBe(SubscriberStatus::Trial);
    expect($subscriber->trial_ends_at?->toDateString())->toBe(now()->addDays(14)->toDateString());
    expect($subscriber->cr_number)->toBe('1010123456');
    expect($subscriber->branches)->toHaveCount(1);
    expect($subscriber->branches->first()->name)->toBe('فرع العليا');
    expect($subscriber->branches->first()->building_no)->toBe('1234');
    expect($subscriber->branches->first()->district)->toBe('العليا');
    expect($subscriber->users)->toHaveCount(1);

    $user = User::query()->where('phone', '501234567')->first();
    expect($user)->not->toBeNull();
    expect(Hash::check('secret123', $user->password))->toBeTrue();
    expect($user->must_change_password)->toBeFalse();

    $this->withToken($response->json('data.token'))
        ->getJson('/api/v1/subscriber/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.subscriber.slug', 'alnukhba');
});

it('rejects a taken slug during organization step', function () {
    seedSignupPlan();
    Subscriber::factory()->create(['slug' => 'alnukhba']);
    $signupToken = completeSignupAccount();

    $this->postJson('/api/v1/subscriber/auth/signup/organization', [
        'signup_token' => $signupToken,
        'name' => 'نظارات النخبة',
        'slug' => 'alnukhba',
        'cr_number' => '1010123456',
        'accept_terms' => true,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slug']);
});

it('rejects organization without accepting terms', function () {
    seedSignupPlan();
    $signupToken = completeSignupAccount();

    $this->postJson('/api/v1/subscriber/auth/signup/organization', [
        'signup_token' => $signupToken,
        'name' => 'نظارات النخبة',
        'slug' => 'alnukhba',
        'cr_number' => '1010123456',
        'accept_terms' => false,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['accept_terms']);
});
