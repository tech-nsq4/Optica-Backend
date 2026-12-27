<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Expense;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, olaya: Branch, tahlia: Branch, user: User}
 */
function workingBranchContext(bool $multiBranch = true): array
{
    $subscriber = Subscriber::factory()->active()->create(['slug' => 'noor-vision']);
    $olaya = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1', 'name' => 'العليا']);
    $tahlia = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2', 'name' => 'التحلية']);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'phone' => '501112233',
        'username' => 'sara.k',
        'email' => 'sara@noor.test',
        'password' => 'password',
        'all_branches' => false,
        'default_branch_id' => $olaya->id,
    ]);
    $user->branches()->attach($multiBranch ? [$olaya->id, $tahlia->id] : [$olaya->id]);

    return compact('subscriber', 'olaya', 'tahlia', 'user');
}

it('auto-selects the only branch for a single-branch employee at login', function () {
    $ctx = workingBranchContext(multiBranch: false);

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '501112233',
        'password' => 'password',
        'slug' => 'noor-vision',
    ])
        ->assertOk()
        ->assertJsonPath('data.branch_session.requires_selection', false)
        ->assertJsonPath('data.branch_session.working_branch.id', $ctx['olaya']->id)
        ->assertJsonCount(1, 'data.branch_session.branches');
});

it('asks a multi-branch employee to pick the branch of the day before using the system', function () {
    $ctx = workingBranchContext();

    $this->postJson('/api/v1/subscriber/auth/login', [
        'phone' => '501112233',
        'password' => 'password',
        'slug' => 'noor-vision',
    ])
        ->assertOk()
        ->assertJsonPath('data.branch_session.requires_selection', true)
        ->assertJsonPath('data.branch_session.working_branch', null)
        ->assertJsonCount(2, 'data.branch_session.branches');

    Sanctum::actingAs($ctx['user'], ['subscriber']);

    $this->getJson('/api/v1/subscriber/invoices')
        ->assertStatus(409)
        ->assertJsonPath('code', 'branch_selection_required');
});

it('scopes data to the selected branch and blocks other branches', function () {
    $ctx = workingBranchContext();

    Invoice::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['tahlia']->id, 'number' => 'INV-B2-1']);
    $olayaInvoice = Invoice::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['olaya']->id, 'number' => 'INV-B1-1']);
    $olayaExpense = Expense::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['olaya']->id]);

    Sanctum::actingAs($ctx['user'], ['subscriber']);

    $this->postJson('/api/v1/subscriber/auth/branch', ['branch_id' => $ctx['tahlia']->id])
        ->assertOk()
        ->assertJsonPath('data.branch_session.requires_selection', false)
        ->assertJsonPath('data.branch_session.working_branch.name', 'التحلية');

    $this->getJson('/api/v1/subscriber/invoices')
        ->assertOk()
        ->assertJsonCount(1, 'data.invoices')
        ->assertJsonPath('data.invoices.0.number', 'INV-B2-1');

    $this->getJson('/api/v1/subscriber/invoices?branch_id='.$ctx['olaya']->id)->assertForbidden();
    $this->getJson('/api/v1/subscriber/invoices/'.$olayaInvoice->id)->assertNotFound();
    $this->getJson('/api/v1/subscriber/expenses/'.$olayaExpense->id)->assertNotFound();
});

it('rejects selecting a branch the employee is not assigned to', function () {
    $ctx = workingBranchContext(multiBranch: false);
    $foreignBranch = Branch::factory()->create();

    Sanctum::actingAs($ctx['user'], ['subscriber']);

    $this->postJson('/api/v1/subscriber/auth/branch', ['branch_id' => $foreignBranch->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['branch_id']);
});

it('expires the branch selection at the end of the Riyadh day', function () {
    $ctx = workingBranchContext();

    Sanctum::actingAs($ctx['user'], ['subscriber']);

    $this->travelTo(now('Asia/Riyadh')->setTime(10, 0));
    $this->postJson('/api/v1/subscriber/auth/branch', ['branch_id' => $ctx['tahlia']->id])->assertOk();
    $this->getJson('/api/v1/subscriber/invoices')->assertOk();

    $this->travelTo(now('Asia/Riyadh')->addDay()->setTime(8, 0));
    $this->getJson('/api/v1/subscriber/invoices')->assertStatus(409);
});

it('applies revoked branch access immediately', function () {
    $ctx = workingBranchContext();

    Sanctum::actingAs($ctx['user'], ['subscriber']);

    $this->postJson('/api/v1/subscriber/auth/branch', ['branch_id' => $ctx['tahlia']->id])->assertOk();
    $this->getJson('/api/v1/subscriber/invoices')->assertOk();

    $ctx['user']->branches()->detach($ctx['tahlia']->id);

    $this->getJson('/api/v1/subscriber/invoices')
        ->assertOk()
        ->assertJsonCount(0, 'data.invoices');
    $this->getJson('/api/v1/subscriber/auth/branch')
        ->assertOk()
        ->assertJsonPath('data.branch_session.working_branch.id', $ctx['olaya']->id);
});

it('lets all-branch staff work without picking a branch', function () {
    $ctx = workingBranchContext();
    $ctx['user']->forceFill(['all_branches' => true])->save();

    Invoice::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['olaya']->id]);
    Invoice::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['tahlia']->id]);

    Sanctum::actingAs($ctx['user'], ['subscriber']);

    $this->getJson('/api/v1/subscriber/auth/branch')
        ->assertOk()
        ->assertJsonPath('data.branch_session.all_branches', true)
        ->assertJsonPath('data.branch_session.requires_selection', false);

    $this->getJson('/api/v1/subscriber/invoices')
        ->assertOk()
        ->assertJsonCount(2, 'data.invoices');
});

it('shows a system admin the operations of all assigned branches without picking a branch', function () {
    $ctx = workingBranchContext();
    $ctx['user']->forceFill(['is_system_admin' => true])->save();
    $otherBranch = Branch::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'code' => 'B3', 'name' => 'الشاطئ']);

    Invoice::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['olaya']->id, 'number' => 'INV-B1']);
    Invoice::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['tahlia']->id, 'number' => 'INV-B2']);
    Invoice::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $otherBranch->id, 'number' => 'INV-B3']);
    Expense::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['olaya']->id]);
    Expense::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $ctx['tahlia']->id]);
    $hiddenExpense = Expense::factory()->create(['subscriber_id' => $ctx['subscriber']->id, 'branch_id' => $otherBranch->id]);

    Sanctum::actingAs($ctx['user'], ['subscriber']);

    $this->getJson('/api/v1/subscriber/auth/branch')
        ->assertOk()
        ->assertJsonPath('data.branch_session.is_system_admin', true)
        ->assertJsonPath('data.branch_session.requires_selection', false)
        ->assertJsonCount(2, 'data.branch_session.branches');

    $numbers = collect($this->getJson('/api/v1/subscriber/invoices')->assertOk()->json('data.invoices'))->pluck('number')->sort()->values()->all();
    expect($numbers)->toBe(['INV-B1', 'INV-B2']);

    $this->getJson('/api/v1/subscriber/invoices?branch_id='.$ctx['tahlia']->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.invoices')
        ->assertJsonPath('data.invoices.0.number', 'INV-B2');

    $this->getJson('/api/v1/subscriber/invoices?branch_id='.$otherBranch->id)->assertForbidden();

    $this->getJson('/api/v1/subscriber/expenses')
        ->assertOk()
        ->assertJsonCount(2, 'data.expenses');
    $this->getJson('/api/v1/subscriber/expenses/'.$hiddenExpense->id)->assertNotFound();

    $this->getJson('/api/v1/subscriber/treasury')->assertOk();
    $this->getJson('/api/v1/subscriber/journal')->assertOk();
});

it('sets the system admin flag on a team member', function () {
    $ctx = workingBranchContext();
    $owner = User::factory()->forSubscriber($ctx['subscriber'])->create(['all_branches' => true]);

    Sanctum::actingAs($owner, ['subscriber']);

    $this->putJson('/api/v1/subscriber/team/'.$ctx['user']->id, ['is_system_admin' => true])
        ->assertOk()
        ->assertJsonPath('data.member.is_system_admin', true)
        ->assertJsonPath('data.member.all_branches', false);

    expect($ctx['user']->fresh()->is_system_admin)->toBeTrue();
});

it('logs in with a username or an email instead of the phone', function (string $login) {
    workingBranchContext();

    $this->postJson('/api/v1/subscriber/auth/login', [
        'login' => $login,
        'password' => 'password',
    ])
        ->assertOk()
        ->assertJsonPath('data.user.username', 'sara.k');
})->with(['username' => 'Sara.K', 'email' => 'sara@noor.test', 'phone' => '0501112233']);

it('reports a wrong username login on the login field', function () {
    workingBranchContext();

    $this->postJson('/api/v1/subscriber/auth/login', [
        'login' => 'sara.k',
        'password' => 'wrong-password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['login']);
});

it('rejects a duplicate username for another employee of the same shop', function () {
    $ctx = workingBranchContext();
    $manager = User::factory()->forSubscriber($ctx['subscriber'])->create(['all_branches' => true]);

    Sanctum::actingAs($manager, ['subscriber']);

    $roleId = $this->getJson('/api/v1/subscriber/roles')->json('data.roles.1.id');

    $this->postJson('/api/v1/subscriber/team', [
        'name' => 'موظف جديد',
        'phone' => '507778899',
        'username' => 'SARA.K',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'role_id' => $roleId,
        'branch_scope' => 'all',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['username']);
});
