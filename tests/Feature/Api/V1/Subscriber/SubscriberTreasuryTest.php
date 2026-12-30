<?php

use App\Enums\Subscriber\ExpenseCategory;
use App\Enums\Subscriber\ExpensePaymentMethod;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\TreasuryAccount;
use App\Enums\Subscriber\TreasuryEntryKind;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Expense;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\TreasuryEntry;
use App\Models\User;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, subscriber: Subscriber, branch: Branch}
 */
function treasuryContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'subscriber', 'branch');
}

it('summarizes cash bank cards from payments expenses and vouchers', function () {
    $ctx = treasuryContext();
    $today = now('Asia/Riyadh')->toDateString();

    $sale = Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => InvoiceType::Sale,
        'issued_at' => now(),
        'total' => 150000,
    ]);

    Payment::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'invoice_id' => $sale->id,
        'method' => PaymentMethod::Cash,
        'amount' => 50000,
        'status' => PaymentStatus::Captured,
        'created_at' => now(),
    ]);

    Payment::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'invoice_id' => $sale->id,
        'method' => PaymentMethod::Mada,
        'amount' => 80000,
        'status' => PaymentStatus::Captured,
        'created_at' => now(),
    ]);

    Payment::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'invoice_id' => $sale->id,
        'method' => PaymentMethod::Transfer,
        'amount' => 20000,
        'status' => PaymentStatus::Captured,
        'created_at' => now(),
    ]);

    Expense::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'expense_date' => $today,
        'category' => ExpenseCategory::Utilities,
        'amount' => 10000,
        'tax' => 1500,
        'total' => 11500,
        'method' => ExpensePaymentMethod::Cash,
    ]);

    $this->postJson('/api/v1/subscriber/treasury/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $today,
        'kind' => 'transfer',
        'account' => 'cash',
        'target_account' => 'bank',
        'amount' => 5000,
        'description' => 'إيداع يومي',
    ])->assertCreated();

    $response = $this->getJson('/api/v1/subscriber/treasury?from='.$today.'&to='.$today)
        ->assertOk();

    // cash: +50000 -11500 -5000 transfer = in 50000, out 16500, net 33500
    $response
        ->assertJsonPath('data.cash.in', 50000)
        ->assertJsonPath('data.cash.out', 16500)
        ->assertJsonPath('data.cash.net', 33500)
        ->assertJsonPath('data.bank.in', 25000) // transfer 5000 + sale transfer 20000
        ->assertJsonPath('data.bank.out', 0)
        ->assertJsonPath('data.cards.in', 80000)
        ->assertJsonPath('data.total_net', 58500) // cash.net + bank.net
        ->assertJsonPath('data.entries.0.kind', 'transfer');
});

it('creates provider settlement and moves net to bank', function () {
    $ctx = treasuryContext();
    $today = now('Asia/Riyadh')->toDateString();

    $sale = Invoice::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'type' => InvoiceType::Sale,
        'issued_at' => now(),
        'total' => 100000,
    ]);
    Payment::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'invoice_id' => $sale->id,
        'method' => PaymentMethod::Tamara,
        'amount' => 100000,
        'status' => PaymentStatus::Captured,
        'created_at' => now(),
    ]);

    $create = $this->postJson('/api/v1/subscriber/treasury/provider-settlements', [
        'branch_id' => $ctx['branch']->id,
        'provider' => 'تمارا',
        'settle_date' => $today,
        'gross' => 100000,
        'fee' => 5000,
        'fee_tax' => 750,
        'reference' => 'TAM-1',
    ])->assertCreated();

    $create
        ->assertJsonPath('data.settlement.provider', 'tamara')
        ->assertJsonPath('data.settlement.net_to_bank', 94250);

    $this->getJson('/api/v1/subscriber/treasury?from='.$today.'&to='.$today)
        ->assertOk()
        ->assertJsonPath('data.providers.out', 100000)
        ->assertJsonPath('data.bank.in', 94250)
        ->assertJsonPath('data.provider_settlements.0.provider', 'tamara');

    $id = $create->json('data.settlement.id');

    $this->postJson('/api/v1/subscriber/treasury/provider-settlements/'.$id.'/void', [
        'reason' => 'خطأ في المبلغ',
    ])->assertOk()->assertJsonPath('data.settlement.voided', true);

    $this->getJson('/api/v1/subscriber/treasury?from='.$today.'&to='.$today)
        ->assertOk()
        ->assertJsonPath('data.providers.out', 0)
        ->assertJsonPath('data.bank.in', 0);
});

it('locks the accounting period and rejects new vouchers', function () {
    $ctx = treasuryContext();
    $today = now('Asia/Riyadh')->toDateString();

    $this->postJson('/api/v1/subscriber/treasury/period-lock', [
        'date' => $today,
    ])->assertOk()->assertJsonPath('data.locked_until', $today);

    $this->getJson('/api/v1/subscriber/treasury')
        ->assertOk()
        ->assertJsonPath('data.locked_until', $today);

    $this->postJson('/api/v1/subscriber/treasury/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $today,
        'kind' => 'in',
        'account' => 'cash',
        'amount' => 1000,
    ])->assertStatus(422);
});

it('lets only the owner move the period lock back', function () {
    $ctx = treasuryContext();
    app(RoleService::class)->ensureDefaults($ctx['subscriber']);
    $roleId = fn (string $key): int => (int) Role::query()
        ->where('subscriber_id', $ctx['subscriber']->id)
        ->where('key', $key)
        ->value('id');

    $accountant = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'chief_accountant',
        'name' => 'محاسب أول',
        'is_system' => false,
        'permissions' => ['settings.manage'],
    ]);
    $ctx['user']->update(['role_id' => $accountant->id]);

    $this->postJson('/api/v1/subscriber/treasury/period-lock', ['date' => '2026-11-30'])
        ->assertOk();
    $this->postJson('/api/v1/subscriber/treasury/period-lock', ['date' => '2026-12-15'])
        ->assertOk()
        ->assertJsonPath('data.locked_until', '2026-12-15');
    $this->postJson('/api/v1/subscriber/treasury/period-lock', ['date' => '2026-11-30'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('date');

    $owner = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => true,
        'role_id' => $roleId('owner'),
    ]);
    Sanctum::actingAs($owner, ['subscriber']);

    $this->postJson('/api/v1/subscriber/treasury/period-lock', ['date' => '2026-11-30'])
        ->assertOk()
        ->assertJsonPath('data.locked_until', '2026-11-30');
});

it('deletes a treasury entry and hides foreign entries', function () {
    $ctx = treasuryContext();

    $entry = TreasuryEntry::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'kind' => TreasuryEntryKind::In,
        'account' => TreasuryAccount::Cash,
        'amount' => 3000,
    ]);

    $this->deleteJson('/api/v1/subscriber/treasury/entries/'.$entry->id)
        ->assertOk();

    expect(TreasuryEntry::query()->whereKey($entry->id)->exists())->toBeFalse();

    $other = Subscriber::factory()->active()->create();
    $otherBranch = Branch::factory()->create(['subscriber_id' => $other->id]);
    $foreign = TreasuryEntry::factory()->create([
        'subscriber_id' => $other->id,
        'branch_id' => $otherBranch->id,
        'amount' => 999,
    ]);

    $this->deleteJson('/api/v1/subscriber/treasury/entries/'.$foreign->id)
        ->assertNotFound();
});
