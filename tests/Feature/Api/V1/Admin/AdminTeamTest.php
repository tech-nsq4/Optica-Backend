<?php

use App\Enums\Admin\AdminPermission;
use App\Enums\Admin\AdminRole;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to team endpoints', function () {
    $this->getJson('/api/v1/admin/team')->assertUnauthorized();
    $this->getJson('/api/v1/admin/team/roles')->assertUnauthorized();
    $this->postJson('/api/v1/admin/team', [])->assertUnauthorized();
});

it('forbids support admins from managing the team', function () {
    $support = Admin::factory()->support()->create();

    Sanctum::actingAs($support, ['admin']);

    $this->getJson('/api/v1/admin/team')->assertForbidden();
    $this->getJson('/api/v1/admin/plans')->assertForbidden();
    $this->getJson('/api/v1/admin/health')->assertOk();
});

it('lists team members and the role permission matrix for a platform owner', function () {
    $owner = Admin::factory()->create([
        'name' => 'Hazem',
        'email' => 'hazem@nasaq.sa',
        'two_factor_confirmed_at' => now(),
        'last_login_at' => now(),
    ]);
    Admin::factory()->support()->create([
        'name' => 'Sara',
        'email' => 'sara@nasaq.sa',
        'two_factor_confirmed_at' => now(),
        'last_login_at' => now()->subHour(),
    ]);

    Sanctum::actingAs($owner, ['admin']);

    $this->getJson('/api/v1/admin/team')
        ->assertOk()
        ->assertJsonPath('data.members.0.email', 'hazem@nasaq.sa')
        ->assertJsonPath('data.members.0.is_protected', true)
        ->assertJsonPath('data.members.0.two_factor_status', 'enabled')
        ->assertJsonPath('data.members.1.role', AdminRole::Support->value);

    $roles = $this->getJson('/api/v1/admin/team/roles')
        ->assertOk()
        ->assertJsonPath('data.roles.0.key', AdminRole::PlatformOwner->value)
        ->json('data.permissions');

    $permissionKeys = collect($roles)->pluck('key');

    expect($permissionKeys)->toContain(AdminPermission::DashboardView->value)
        ->and($permissionKeys)->toContain(AdminPermission::TeamManage->value)
        ->and(collect($roles)->firstWhere('key', AdminPermission::PlansManage->value)['grants']['support'])
        ->toBe('deny')
        ->and(collect($roles)->firstWhere('key', AdminPermission::SubscribersImpersonateFull->value)['grants']['support'])
        ->toBe('owner_approval');
});

it('invites a team member with an approved work email', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);

    Sanctum::actingAs($owner, ['admin']);

    $this->postJson('/api/v1/admin/team', [
        'name' => 'Khaled',
        'email' => 'khaled@nasaq.sa',
        'role' => AdminRole::Finance->value,
    ])
        ->assertCreated()
        ->assertJsonPath('data.member.email', 'khaled@nasaq.sa')
        ->assertJsonPath('data.member.role', AdminRole::Finance->value)
        ->assertJsonPath('data.member.status', 'invited')
        ->assertJsonPath('data.member.two_factor_status', 'pending');

    $this->assertDatabaseHas('admins', [
        'email' => 'khaled@nasaq.sa',
        'role' => AdminRole::Finance->value,
        'is_active' => 1,
    ]);

    expect(PlatformAuditLog::query()->where('action', 'admin.team.invited')->exists())->toBeTrue();
});

it('validates team invite payload and email domain', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);
    Sanctum::actingAs($owner, ['admin']);

    $this->postJson('/api/v1/admin/team', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email', 'role']);

    $this->postJson('/api/v1/admin/team', [
        'name' => 'External',
        'email' => 'user@gmail.com',
        'role' => AdminRole::Support->value,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->postJson('/api/v1/admin/team', [
        'name' => 'Owner Invite',
        'email' => 'second-owner@nasaq.sa',
        'role' => AdminRole::PlatformOwner->value,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);
});

it('updates a team member and can require two-factor setup', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);
    $member = Admin::factory()->finance()->create([
        'email' => 'khaled@nasaq.sa',
        'two_factor_required' => false,
        'two_factor_confirmed_at' => null,
    ]);

    Sanctum::actingAs($owner, ['admin']);

    $this->putJson('/api/v1/admin/team/'.$member->id, [
        'name' => 'Khaled Ibrahim',
        'two_factor_required' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.member.name', 'Khaled Ibrahim')
        ->assertJsonPath('data.member.two_factor_required', true)
        ->assertJsonPath('data.member.two_factor_status', 'pending');
});

it('suspends a non-owner team member and revokes tokens', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);
    $member = Admin::factory()->support()->create([
        'email' => 'sara@nasaq.sa',
        'last_login_at' => now(),
    ]);
    $token = $member->createToken('admin', ['admin'])->plainTextToken;

    Sanctum::actingAs($owner, ['admin']);

    $this->postJson('/api/v1/admin/team/'.$member->id.'/suspend')
        ->assertOk()
        ->assertJsonPath('data.member.status', 'suspended')
        ->assertJsonPath('data.member.is_active', false);

    expect($member->fresh()->tokens()->count())->toBe(0)
        ->and(PlatformAuditLog::query()->where('action', 'admin.team.suspended')->exists())->toBeTrue();

    app('auth')->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/auth/me')
        ->assertUnauthorized();
});

it('updates a team member password and revokes their tokens', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);
    $member = Admin::factory()->support()->create(['email' => 'sara@nasaq.sa']);
    $token = $member->createToken('admin', ['admin'])->plainTextToken;

    Sanctum::actingAs($owner, ['admin']);

    $this->putJson('/api/v1/admin/team/'.$member->id.'/password', [
        'password' => 'NewSecret123',
        'password_confirmation' => 'NewSecret123',
    ])
        ->assertOk()
        ->assertJsonPath('data.member.id', $member->id);

    expect(Hash::check('NewSecret123', $member->fresh()->password))->toBeTrue()
        ->and($member->fresh()->tokens()->count())->toBe(0)
        ->and(PlatformAuditLog::query()->where('action', 'admin.team.password_updated')->exists())->toBeTrue();

    app('auth')->forgetGuards();

    $this->withToken($token)
        ->getJson('/api/v1/admin/auth/me')
        ->assertUnauthorized();
});

it('keeps team member sessions when logout_all is false', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);
    $member = Admin::factory()->finance()->create(['email' => 'khaled@nasaq.sa']);
    $member->createToken('admin', ['admin']);

    Sanctum::actingAs($owner, ['admin']);

    $this->putJson('/api/v1/admin/team/'.$member->id.'/password', [
        'password' => 'NewSecret123',
        'password_confirmation' => 'NewSecret123',
        'logout_all' => false,
    ])->assertOk();

    expect(Hash::check('NewSecret123', $member->fresh()->password))->toBeTrue()
        ->and($member->fresh()->tokens()->count())->toBe(1);
});

it('validates the team member password payload', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);
    $member = Admin::factory()->support()->create(['email' => 'sara@nasaq.sa']);

    Sanctum::actingAs($owner, ['admin']);

    $this->putJson('/api/v1/admin/team/'.$member->id.'/password', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    $this->putJson('/api/v1/admin/team/'.$member->id.'/password', [
        'password' => 'nodigits',
        'password_confirmation' => 'nodigits',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    $this->putJson('/api/v1/admin/team/'.$member->id.'/password', [
        'password' => 'NewSecret123',
        'password_confirmation' => 'Mismatch123',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);
});

it('does not allow updating the password of a platform owner or yourself', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);
    $otherOwner = Admin::factory()->create(['email' => 'hazem@nasaq.sa']);
    $payload = ['password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'];

    Sanctum::actingAs($owner, ['admin']);

    $this->putJson('/api/v1/admin/team/'.$otherOwner->id.'/password', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['admin']);

    $this->putJson('/api/v1/admin/team/'.$owner->id.'/password', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['admin']);
});

it('forbids support admins from updating team member passwords', function () {
    $support = Admin::factory()->support()->create();
    $member = Admin::factory()->finance()->create();

    Sanctum::actingAs($support, ['admin']);

    $this->putJson('/api/v1/admin/team/'.$member->id.'/password', [
        'password' => 'NewSecret123',
        'password_confirmation' => 'NewSecret123',
    ])->assertForbidden();
});

it('does not allow suspending a platform owner or yourself', function () {
    $owner = Admin::factory()->create(['email' => 'owner@nasaq.sa']);
    $otherOwner = Admin::factory()->create(['email' => 'hazem@nasaq.sa']);

    Sanctum::actingAs($owner, ['admin']);

    $this->postJson('/api/v1/admin/team/'.$otherOwner->id.'/suspend')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['admin']);

    $this->postJson('/api/v1/admin/team/'.$owner->id.'/suspend')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['admin']);
});
