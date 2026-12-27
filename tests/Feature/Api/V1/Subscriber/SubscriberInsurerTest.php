<?php

use App\Models\Shared\Insurer;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function insurerListUser(): User
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'Main',
        'building_no' => '1234',
        'street' => 'Street',
        'district' => 'District',
        'city' => 'Riyadh',
        'postal_code' => '12345',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    return User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
}

it('rejects unauthenticated access to subscriber insurers', function () {
    $this->getJson('/api/v1/subscriber/insurers')->assertUnauthorized();
});

it('lists only active insurers for a shop', function () {
    $user = insurerListUser();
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

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/insurers')
        ->assertOk()
        ->assertJsonCount(1, 'data.insurers')
        ->assertJsonPath('data.insurers.0.nphies_payer_id', 'INS-BUPA')
        ->assertJsonPath('data.insurers.0.name', 'Bupa Arabia');
});
