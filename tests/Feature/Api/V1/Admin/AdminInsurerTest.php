<?php

use App\Models\Admin\Admin;
use App\Models\Shared\Insurer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to insurers', function () {
    $this->getJson('/api/v1/admin/insurers')->assertUnauthorized();
    $this->postJson('/api/v1/admin/insurers', [])->assertUnauthorized();
    $this->putJson('/api/v1/admin/insurers/1', [])->assertUnauthorized();
    $this->deleteJson('/api/v1/admin/insurers/1')->assertUnauthorized();
});

it('lists insurers for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    Insurer::factory()->create([
        'name' => 'Bupa Arabia',
        'name_ar' => 'بوبا العربية',
        'nphies_payer_id' => 'INS-BUPA',
        'sort' => 1,
    ]);
    Insurer::factory()->create([
        'name' => 'Tawuniya',
        'name_ar' => 'التعاونية',
        'nphies_payer_id' => 'INS-TAWN',
        'sort' => 2,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/insurers')
        ->assertOk()
        ->assertJsonPath('data.insurers.0.nphies_payer_id', 'INS-BUPA')
        ->assertJsonPath('data.insurers.1.nphies_payer_id', 'INS-TAWN');
});

it('filters insurers by active_only and search', function () {
    $admin = Admin::factory()->create();
    Insurer::factory()->create([
        'name' => 'Bupa Arabia',
        'nphies_payer_id' => 'INS-BUPA',
        'is_active' => true,
        'sort' => 1,
    ]);
    Insurer::factory()->create([
        'name' => 'Inactive Co',
        'nphies_payer_id' => 'INS-DEAD',
        'is_active' => false,
        'sort' => 2,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/insurers?active_only=true')
        ->assertOk()
        ->assertJsonCount(1, 'data.insurers')
        ->assertJsonPath('data.insurers.0.nphies_payer_id', 'INS-BUPA');

    $this->getJson('/api/v1/admin/insurers?q=DEAD')
        ->assertOk()
        ->assertJsonCount(1, 'data.insurers')
        ->assertJsonPath('data.insurers.0.nphies_payer_id', 'INS-DEAD');
});

it('creates an insurer for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/insurers', [
        'name' => 'Walaa Insurance',
        'name_ar' => 'ولاء للتأمين',
        'nphies_payer_id' => 'ins-wala',
    ])
        ->assertCreated()
        ->assertJsonPath('data.insurer.name', 'Walaa Insurance')
        ->assertJsonPath('data.insurer.nphies_payer_id', 'INS-WALA');

    $this->assertDatabaseHas('insurers', [
        'nphies_payer_id' => 'INS-WALA',
        'name_ar' => 'ولاء للتأمين',
    ]);
});

it('shows updates and soft-deletes an insurer', function () {
    $admin = Admin::factory()->create();
    $insurer = Insurer::factory()->create([
        'name' => 'Bupa Arabia',
        'nphies_payer_id' => 'INS-BUPA',
        'is_active' => true,
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson("/api/v1/admin/insurers/{$insurer->id}")
        ->assertOk()
        ->assertJsonPath('data.insurer.nphies_payer_id', 'INS-BUPA');

    $this->putJson("/api/v1/admin/insurers/{$insurer->id}", [
        'name' => 'Bupa Arabia Updated',
        'is_active' => false,
    ])
        ->assertOk()
        ->assertJsonPath('data.insurer.name', 'Bupa Arabia Updated')
        ->assertJsonPath('data.insurer.is_active', false);

    $this->deleteJson("/api/v1/admin/insurers/{$insurer->id}")
        ->assertOk()
        ->assertJsonPath('message', 'Insurer deleted successfully.');

    $this->assertSoftDeleted('insurers', ['id' => $insurer->id]);
});

it('validates insurer create payload', function () {
    $admin = Admin::factory()->create();
    Insurer::factory()->create(['nphies_payer_id' => 'INS-BUPA']);

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/insurers', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'nphies_payer_id']);

    $this->postJson('/api/v1/admin/insurers', [
        'name' => 'Duplicate',
        'nphies_payer_id' => 'INS-BUPA',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['nphies_payer_id']);
});
