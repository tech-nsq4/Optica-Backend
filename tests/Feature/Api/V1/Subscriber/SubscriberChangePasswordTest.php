<?php

use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated password changes', function () {
    $this->postJson('/api/v1/subscriber/auth/password/change', [
        'current_password' => 'password',
        'password' => 'newpass12',
        'password_confirmation' => 'newpass12',
    ])->assertUnauthorized();
});

it('changes the authenticated user password and clears the must-change flag', function () {
    $subscriber = Subscriber::factory()->active()->create(['slug' => 'cycle-shop']);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'phone' => '509991227',
        'password' => 'CycleShop1',
        'must_change_password' => true,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/auth/password/change', [
        'current_password' => 'CycleShop1',
        'password' => 'CycleShop2',
        'password_confirmation' => 'CycleShop2',
    ])
        ->assertOk()
        ->assertJsonPath('data.must_change_password', false)
        ->assertJsonPath('data.user.must_change_password', false);

    expect(Hash::check('CycleShop2', $user->fresh()->password))->toBeTrue();
    expect($user->fresh()->must_change_password)->toBeFalse();
});

it('rejects a wrong current password with 422', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $user = User::factory()->forSubscriber($subscriber)->create([
        'password' => 'CycleShop1',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/auth/password/change', [
        'current_password' => 'WrongPass1',
        'password' => 'CycleShop2',
        'password_confirmation' => 'CycleShop2',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password'])
        ->assertJsonPath('errors.current_password.0', 'The current password is incorrect.');
});
