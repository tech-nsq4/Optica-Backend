<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\UserPermissionOverride;
use App\Models\User;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch}
 */
function permissionShop(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);

    app(RoleService::class)->ensureDefaults($subscriber);

    return compact('subscriber', 'branch');
}

it('allows an owner to manage the team', function () {
    $shop = permissionShop();
    $ownerRole = Role::query()
        ->where('subscriber_id', $shop['subscriber']->id)
        ->where('key', 'owner')
        ->firstOrFail();

    $user = User::factory()->forSubscriber($shop['subscriber'])->create([
        'role_id' => $ownerRole->id,
        'all_branches' => true,
        'default_branch_id' => $shop['branch']->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/team')->assertOk();
});

it('forbids a cashier from managing the team', function () {
    $shop = permissionShop();
    $cashierRole = Role::query()
        ->where('subscriber_id', $shop['subscriber']->id)
        ->where('key', 'cashier')
        ->firstOrFail();

    $user = User::factory()->forSubscriber($shop['subscriber'])->create([
        'role_id' => $cashierRole->id,
        'all_branches' => true,
        'default_branch_id' => $shop['branch']->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/team')
        ->assertForbidden()
        ->assertJsonPath('message', 'You do not have permission to perform this action.');
});

it('honours an allow override on top of a restricted role', function () {
    $shop = permissionShop();
    $cashierRole = Role::query()
        ->where('subscriber_id', $shop['subscriber']->id)
        ->where('key', 'cashier')
        ->firstOrFail();

    $user = User::factory()->forSubscriber($shop['subscriber'])->create([
        'role_id' => $cashierRole->id,
        'all_branches' => true,
        'default_branch_id' => $shop['branch']->id,
    ]);

    UserPermissionOverride::factory()->create([
        'user_id' => $user->id,
        'permission' => 'team.manage',
        'effect' => 'allow',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/team')->assertOk();
});

it('honours a deny override even for an owner', function () {
    $shop = permissionShop();
    $ownerRole = Role::query()
        ->where('subscriber_id', $shop['subscriber']->id)
        ->where('key', 'owner')
        ->firstOrFail();

    $user = User::factory()->forSubscriber($shop['subscriber'])->create([
        'role_id' => $ownerRole->id,
        'all_branches' => true,
        'default_branch_id' => $shop['branch']->id,
    ]);

    UserPermissionOverride::factory()->create([
        'user_id' => $user->id,
        'permission' => 'team.manage',
        'effect' => 'deny',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/team')->assertForbidden();
});
