<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, subscriber: Subscriber}
 */
function roleContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
    app(RoleService::class)->ensureDefaults($subscriber);
    $ownerRole = Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->firstOrFail();

    $user = User::factory()->forSubscriber($subscriber)->create([
        'role_id' => $ownerRole->id,
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'subscriber');
}

it('lists default roles with catalogue', function () {
    $ctx = roleContext();

    $this->getJson('/api/v1/subscriber/roles')
        ->assertOk()
        ->assertJsonPath('data.roles.0.key', 'owner')
        ->assertJsonStructure([
            'data' => [
                'roles' => [
                    ['id', 'key', 'name', 'permissions', 'limits'],
                ],
                'catalogue' => [
                    ['key', 'label', 'permissions'],
                ],
            ],
        ]);

    expect(Role::query()->where('subscriber_id', $ctx['subscriber']->id)->count())->toBeGreaterThanOrEqual(6);
});

it('repairs an owner without role_id and allows listing roles', function () {
    $subscriber = Subscriber::factory()->active()->create([
        'owner_phone' => '509998877',
    ]);
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'phone' => '509998877',
        'title' => 'Owner',
        'role_id' => null,
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    expect(Role::query()->where('subscriber_id', $subscriber->id)->count())->toBe(0);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/roles')
        ->assertOk()
        ->assertJsonPath('data.roles.0.key', 'owner');

    expect($user->fresh()->role_id)->not->toBeNull()
        ->and(Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->exists())->toBeTrue();
});

it('creates updates and deletes a custom role', function () {
    $ctx = roleContext();

    $created = $this->postJson('/api/v1/subscriber/roles', [
        'name' => 'كاشير أول',
        'description' => 'مخصص',
        'copy_from' => 'cashier',
        'limits' => [
            'max_discount_pct' => 15,
            'max_return_amount' => 50000,
            'invoice_days' => 7,
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.role.name', 'كاشير أول')
        ->assertJsonPath('data.role.limits.max_discount_pct', 15);

    $id = $created->json('data.role.id');
    expect($created->json('data.role.permissions'))->toContain('sales.create');

    $this->putJson('/api/v1/subscriber/roles/'.$id, [
        'permissions' => ['dashboard.view', 'sales.create'],
        'limits' => ['max_discount_pct' => 20],
    ])
        ->assertOk()
        ->assertJsonPath('data.role.permissions', ['dashboard.view', 'sales.create'])
        ->assertJsonPath('data.role.limits.max_discount_pct', 20);

    $ownerId = Role::query()->where('subscriber_id', $ctx['subscriber']->id)->where('key', 'owner')->value('id');

    $this->putJson('/api/v1/subscriber/roles/'.$ownerId, [
        'name' => 'hack',
    ])->assertUnprocessable();

    $this->deleteJson('/api/v1/subscriber/roles/'.$id)->assertOk();
    expect(Role::query()->whereKey($id)->exists())->toBeFalse();
});
