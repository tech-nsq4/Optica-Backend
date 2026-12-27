<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Lab;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function labUser(): User
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
    ]);

    return User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
}

it('lists labs and seeds the internal default', function () {
    $user = labUser();
    Lab::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'معمل إيسيلور',
        'is_active' => true,
    ]);
    Lab::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'معطل',
        'is_active' => false,
    ]);
    Lab::factory()->create(['name' => 'Other Shop Lab']);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/labs')
        ->assertOk()
        ->assertJsonCount(3, 'data.labs');

    $this->getJson('/api/v1/subscriber/labs?active_only=true')
        ->assertOk()
        ->assertJsonCount(2, 'data.labs');

    $this->getJson('/api/v1/subscriber/labs?q=إيسيلور')
        ->assertOk()
        ->assertJsonCount(1, 'data.labs')
        ->assertJsonPath('data.labs.0.name', 'معمل إيسيلور');
});

it('creates a lab', function () {
    $user = labUser();
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/labs', [
        'name' => 'معمل زينيس',
        'phone' => '0112345678',
        'email' => 'lab@zenis.test',
        'is_internal' => false,
    ])
        ->assertCreated()
        ->assertJsonPath('data.lab.name', 'معمل زينيس')
        ->assertJsonPath('data.lab.phone', '0112345678')
        ->assertJsonPath('data.lab.is_active', true);

    $this->assertDatabaseHas('labs', [
        'subscriber_id' => $user->subscriber_id,
        'name' => 'معمل زينيس',
    ]);
});

it('rejects duplicate lab names in the same shop', function () {
    $user = labUser();
    Lab::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'معمل إيسيلور',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/labs', ['name' => 'معمل إيسيلور'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('shows updates and soft-deletes a lab', function () {
    $user = labUser();
    $lab = Lab::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'معمل خارجي',
        'is_active' => true,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/labs/'.$lab->id)
        ->assertOk()
        ->assertJsonPath('data.lab.name', 'معمل خارجي');

    $this->putJson('/api/v1/subscriber/labs/'.$lab->id, [
        'name' => 'معمل خارجي محدّث',
        'is_active' => false,
        'email' => 'ops@lab.test',
    ])
        ->assertOk()
        ->assertJsonPath('data.lab.name', 'معمل خارجي محدّث')
        ->assertJsonPath('data.lab.is_active', false)
        ->assertJsonPath('data.lab.email', 'ops@lab.test');

    $this->deleteJson('/api/v1/subscriber/labs/'.$lab->id)
        ->assertOk()
        ->assertJsonPath('message', 'Lab deleted successfully.');

    $this->assertSoftDeleted('labs', ['id' => $lab->id]);
});

it('blocks deleting the internal lab or a lab with orders', function () {
    $user = labUser();
    Sanctum::actingAs($user, ['subscriber']);

    $internalId = $this->getJson('/api/v1/subscriber/labs')
        ->assertOk()
        ->json('data.labs.0.id');

    expect(Lab::query()->findOrFail($internalId)->is_internal)->toBeTrue();

    $this->deleteJson('/api/v1/subscriber/labs/'.$internalId)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lab']);

    $lab = Lab::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'name' => 'معمل عليه طلبات',
    ]);

    Order::factory()->create([
        'subscriber_id' => $user->subscriber_id,
        'branch_id' => $user->default_branch_id,
        'lab_id' => $lab->id,
    ]);

    $this->deleteJson('/api/v1/subscriber/labs/'.$lab->id)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lab']);
});

it('hides another shop lab', function () {
    $user = labUser();
    $other = Subscriber::factory()->active()->create();
    $foreign = Lab::factory()->create(['subscriber_id' => $other->id, 'name' => 'Foreign']);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/labs/'.$foreign->id)->assertNotFound();
});
