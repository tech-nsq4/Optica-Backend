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
 * @return array{owner: User, branch: Branch, cashierRole: Role, otherBranch: Branch}
 */
function teamContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);
    $otherBranch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B2',
        'name' => 'التحلية',
    ]);

    app(RoleService::class)->ensureDefaults($subscriber);
    $ownerRole = Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->firstOrFail();
    $cashierRole = Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'cashier')->firstOrFail();

    $owner = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'عبدالرحمن السالم',
        'phone' => '505551212',
        'role_id' => $ownerRole->id,
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($owner, ['subscriber']);

    return compact('owner', 'branch', 'cashierRole', 'otherBranch');
}

it('lists team members with usage and creates an employee', function () {
    $ctx = teamContext();

    $this->getJson('/api/v1/subscriber/team')
        ->assertOk()
        ->assertJsonPath('data.usage.used', 1)
        ->assertJsonPath('data.members.0.role.key', 'owner');

    $this->postJson('/api/v1/subscriber/team', [
        'name' => 'سلطان العمري',
        'phone' => '0533310987',
        'password' => 'Secret12',
        'password_confirmation' => 'Secret12',
        'role_id' => $ctx['cashierRole']->id,
        'branch_scope' => 'some',
        'branch_ids' => [$ctx['branch']->id],
        'default_branch_id' => $ctx['branch']->id,
        'must_change_password' => true,
        'overrides' => [
            ['permission' => 'returns.create', 'effect' => 'allow'],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.member.name', 'سلطان العمري')
        ->assertJsonPath('data.member.phone', '533310987')
        ->assertJsonPath('data.member.role.key', 'cashier')
        ->assertJsonPath('data.member.branches.0.code', 'B1')
        ->assertJsonPath('data.member.overrides.0.permission', 'returns.create');

    expect(User::query()->where('subscriber_id', $ctx['owner']->subscriber_id)->count())->toBe(2);
});

it('grants and revokes all-branch access with the all_branches input', function () {
    $ctx = teamContext();

    $memberId = $this->postJson('/api/v1/subscriber/team', [
        'name' => 'مدير النظام',
        'phone' => '533310111',
        'password' => 'Secret12',
        'password_confirmation' => 'Secret12',
        'role_id' => $ctx['cashierRole']->id,
        'all_branches' => true,
    ])
        ->assertCreated()
        ->assertJsonPath('data.member.all_branches', true)
        ->json('data.member.id');

    $this->putJson('/api/v1/subscriber/team/'.$memberId, [
        'all_branches' => false,
        'branch_ids' => [$ctx['branch']->id, $ctx['otherBranch']->id],
    ])
        ->assertOk()
        ->assertJsonPath('data.member.all_branches', false)
        ->assertJsonCount(2, 'data.member.branches');

    $this->putJson('/api/v1/subscriber/team/'.$memberId, ['all_branches' => true])
        ->assertOk()
        ->assertJsonPath('data.member.all_branches', true);

    $member = User::query()->findOrFail($memberId);
    Sanctum::actingAs($member, ['subscriber']);

    $this->getJson('/api/v1/subscriber/auth/branch')
        ->assertOk()
        ->assertJsonPath('data.branch_session.all_branches', true)
        ->assertJsonPath('data.branch_session.requires_selection', false);
});

it('stops a branch-restricted manager from granting all-branch access', function () {
    $ctx = teamContext();
    $manager = User::factory()->forSubscriber($ctx['owner']->subscriber)->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['branch']->id,
    ]);
    $manager->branches()->attach($ctx['branch']->id);

    Sanctum::actingAs($manager, ['subscriber']);

    $this->postJson('/api/v1/subscriber/team', [
        'name' => 'موظف جديد',
        'phone' => '533310222',
        'password' => 'Secret12',
        'password_confirmation' => 'Secret12',
        'role_id' => $ctx['cashierRole']->id,
        'all_branches' => true,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['all_branches']);
});

it('protects owner and can suspend activate reset password', function () {
    $ctx = teamContext();

    $member = $this->postJson('/api/v1/subscriber/team', [
        'name' => 'جود الفيفي',
        'phone' => '541122876',
        'password' => 'Secret12',
        'password_confirmation' => 'Secret12',
        'role_id' => $ctx['cashierRole']->id,
        'branch_scope' => 'some',
        'branch_ids' => [$ctx['otherBranch']->id],
        'default_branch_id' => $ctx['otherBranch']->id,
    ])->assertCreated()->json('data.member.id');

    $this->putJson('/api/v1/subscriber/team/'.$ctx['owner']->id, [
        'role_id' => $ctx['cashierRole']->id,
    ])->assertUnprocessable();

    $this->postJson('/api/v1/subscriber/team/'.$ctx['owner']->id.'/suspend')
        ->assertUnprocessable();

    $this->postJson('/api/v1/subscriber/team/'.$member.'/suspend')
        ->assertOk()
        ->assertJsonPath('data.member.is_active', false);

    $this->postJson('/api/v1/subscriber/team/'.$member.'/activate')
        ->assertOk()
        ->assertJsonPath('data.member.is_active', true);

    $this->postJson('/api/v1/subscriber/team/'.$member.'/password', [
        'password' => 'NewPass99',
        'must_change' => true,
        'logout_all' => true,
    ])->assertOk()
        ->assertJsonPath('data.member.must_change_password', true);
});
