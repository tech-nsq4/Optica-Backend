<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Today: a 575 SAR sale in B1 (75 output VAT), a bank expense with 15 SAR input VAT in B1,
 * and a cash expense with 30 SAR input VAT in B2. Net VAT: B1 +60, B2 −30, total 30 SAR.
 *
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, owner: User, today: string}
 */
function vatReturnContext(): array
{
    $subscriber = Subscriber::factory()->active()->withAutoJournal()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    app(RoleService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $otherBranch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2']);

    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
        'sku' => 'FR-VAT-1',
        'price' => 50000,
        'cost' => 20000,
        'track_stock' => true,
        'made_to_order' => false,
        'vat_category' => VatCategory::Standard,
    ]);

    Stock::query()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'qty' => 10,
        'avg_cost' => 20000,
    ]);

    Sanctum::actingAs($owner, ['subscriber']);
    $today = now('Asia/Riyadh')->toDateString();

    test()->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 57500]],
    ])->assertCreated();

    test()->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $branch->id,
        'expense_date' => $today,
        'category' => 'rent',
        'amount' => 10000,
        'tax' => 1500,
        'method' => 'transfer',
    ])->assertCreated();

    test()->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $otherBranch->id,
        'expense_date' => $today,
        'category' => 'maintenance',
        'amount' => 20000,
        'tax' => 3000,
        'method' => 'cash',
    ])->assertCreated();

    $periodEnd = $today;
    test()->travel(1)->days();

    return compact('subscriber', 'branch', 'otherBranch', 'owner', 'periodEnd');
}

/**
 * @return array<string, int>
 */
function vatNetByCode(string $sourceType, int $vatReturnId): array
{
    $totals = [];

    JournalLine::query()
        ->with('account')
        ->whereHas('entry', fn ($query) => $query
            ->where('source_type', $sourceType)
            ->where('source_id', $vatReturnId)
            ->whereNull('voided_at'))
        ->get()
        ->each(function (JournalLine $line) use (&$totals): void {
            $code = $line->account->code;
            $totals[$code] = ($totals[$code] ?? 0) + (int) $line->debit - (int) $line->credit;
        });

    return array_filter($totals, fn (int $net): bool => $net !== 0);
}

/**
 * @return array<string, int>
 */
function vatAccountBalances(): array
{
    return collect(test()->getJson('/api/v1/subscriber/journal/accounts')->assertOk()->json('data.accounts'))
        ->whereIn('code', ['2130', '1150202', '2135'])
        ->pluck('balance', 'code')
        ->all();
}

it('closes vat into one payable per branch, records the payment and cancels it', function () {
    $ctx = vatReturnContext();
    $periodEnd = $ctx['periodEnd'];

    $this->getJson('/api/v1/subscriber/journal/vat-returns/preview?period_to='.$periodEnd)
        ->assertOk()
        ->assertJsonPath('data.period_from', $periodEnd)
        ->assertJsonPath('data.output_vat', 7500)
        ->assertJsonPath('data.input_vat', 4500)
        ->assertJsonPath('data.net_vat', 3000)
        ->assertJsonCount(2, 'data.branches');

    $vatReturnId = $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => $periodEnd])
        ->assertCreated()
        ->assertJsonPath('data.vat_return.status', 'closed')
        ->assertJsonPath('data.vat_return.net_vat', 3000)
        ->assertJsonPath('data.vat_return.branches.0.branch_id', $ctx['branch']->id)
        ->assertJsonPath('data.vat_return.branches.0.net_vat', 6000)
        ->assertJsonPath('data.vat_return.branches.1.net_vat', -3000)
        ->json('data.vat_return.id');

    expect(vatNetByCode('vat_closing', $vatReturnId))->toEqual(['2130' => 7500, '1150202' => -4500, '2135' => -3000])
        ->and(vatAccountBalances())->toEqual(['2130' => 0, '1150202' => 0, '2135' => 3000]);

    $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => $periodEnd])
        ->assertStatus(422)
        ->assertJsonPath('errors.period_to.0', 'VAT is already closed through '.$periodEnd.'.');

    $this->postJson('/api/v1/subscriber/journal/vat-returns/'.$vatReturnId.'/pay', [
        'account' => 'bank',
        'paid_at' => now('Asia/Riyadh')->subDays(2)->toDateString(),
    ])->assertStatus(422)->assertJsonValidationErrors('paid_at');

    $this->postJson('/api/v1/subscriber/journal/vat-returns/'.$vatReturnId.'/pay', [
        'account' => 'bank',
        'paid_at' => now('Asia/Riyadh')->addDay()->toDateString(),
    ])->assertStatus(422)->assertJsonPath('errors.paid_at.0', 'The date cannot be in the future.');

    $bankOutBefore = $this->getJson('/api/v1/subscriber/treasury')->assertOk()->json('data.bank.out');

    $this->postJson('/api/v1/subscriber/journal/vat-returns/'.$vatReturnId.'/pay', [
        'account' => 'bank',
        'paid_at' => $periodEnd,
        'reference' => 'SADAD-1001',
    ])
        ->assertOk()
        ->assertJsonPath('data.vat_return.status', 'paid')
        ->assertJsonPath('data.vat_return.payment_account', 'bank')
        ->assertJsonPath('data.vat_return.payment_reference', 'SADAD-1001')
        ->assertJsonPath('data.vat_return.paid_by.id', $ctx['owner']->id);

    expect(vatNetByCode('vat_payment', $vatReturnId))->toEqual(['2135' => 3000, '1120204' => -3000])
        ->and(vatAccountBalances()['2135'])->toBe(0);

    $this->getJson('/api/v1/subscriber/treasury')->assertOk()->assertJsonPath('data.bank.out', $bankOutBefore + 3000);
    $this->getJson('/api/v1/subscriber/treasury?branch_id='.$ctx['otherBranch']->id)
        ->assertOk()
        ->assertJsonPath('data.bank.in', 3000);

    $this->postJson('/api/v1/subscriber/journal/vat-returns/'.$vatReturnId.'/pay', ['account' => 'bank', 'paid_at' => $periodEnd])
        ->assertStatus(422)
        ->assertJsonValidationErrors('vat_return');

    $this->postJson('/api/v1/subscriber/journal/vat-returns/'.$vatReturnId.'/cancel', ['reason' => 'خطأ في الفترة'])
        ->assertOk()
        ->assertJsonPath('data.vat_return.status', 'cancelled')
        ->assertJsonPath('data.vat_return.cancel_reason', 'خطأ في الفترة');

    expect(vatNetByCode('vat_closing', $vatReturnId))->toBe([])
        ->and(vatNetByCode('vat_payment', $vatReturnId))->toBe([])
        ->and(vatAccountBalances())->toEqual(['2130' => 7500, '1150202' => 4500, '2135' => 0]);

    $this->getJson('/api/v1/subscriber/treasury')->assertOk()->assertJsonPath('data.bank.out', $bankOutBefore);

    $this->getJson('/api/v1/subscriber/journal/vat-returns')
        ->assertOk()
        ->assertJsonPath('data.closed_through', null)
        ->assertJsonPath('data.returns.0.status', 'cancelled');

    $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => $periodEnd])->assertCreated();
});

it('carries later postings into the next return and only cancels the latest one', function () {
    $ctx = vatReturnContext();
    $dayBefore = now('Asia/Riyadh')->subDays(2)->toDateString();
    $outputAccountId = (int) LedgerAccount::query()->where('subscriber_id', $ctx['subscriber']->id)->where('code', '2130')->value('id');
    $cashAccountId = (int) LedgerAccount::query()->where('subscriber_id', $ctx['subscriber']->id)->where('code', '1110')->value('id');

    $this->postJson('/api/v1/subscriber/journal/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => now('Asia/Riyadh')->subDays(5)->toDateString(),
        'lines' => [
            ['account_id' => $cashAccountId, 'debit' => 1000],
            ['account_id' => $outputAccountId, 'credit' => 1000],
        ],
    ])->assertCreated();

    $firstId = $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => $dayBefore])
        ->assertCreated()
        ->assertJsonPath('data.vat_return.period_from', now('Asia/Riyadh')->subDays(5)->toDateString())
        ->assertJsonPath('data.vat_return.net_vat', 1000)
        ->json('data.vat_return.id');

    $this->getJson('/api/v1/subscriber/journal/vat-returns')
        ->assertOk()
        ->assertJsonPath('data.closed_through', $dayBefore)
        ->assertJsonPath('data.next_period_from', $ctx['periodEnd']);

    $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => $ctx['periodEnd']])
        ->assertCreated()
        ->assertJsonPath('data.vat_return.period_from', $ctx['periodEnd'])
        ->assertJsonPath('data.vat_return.net_vat', 3000);

    $this->postJson('/api/v1/subscriber/journal/vat-returns/'.$firstId.'/cancel')
        ->assertStatus(422)
        ->assertJsonPath('errors.vat_return.0', 'Only the latest VAT return can be cancelled.');
});

it('guards vat closing by branch access, balance and locks', function () {
    $ctx = vatReturnContext();

    foreach ([now('Asia/Riyadh'), now('Asia/Riyadh')->addDay()] as $unfinishedDay) {
        $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => $unfinishedDay->toDateString()])
            ->assertStatus(422)
            ->assertJsonPath('errors.period_to.0', 'The VAT period has not ended yet.');
        $this->getJson('/api/v1/subscriber/journal/vat-returns/preview?period_to='.$unfinishedDay->toDateString())
            ->assertStatus(422)
            ->assertJsonValidationErrors('period_to');
    }

    $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => now('Asia/Riyadh')->subDays(10)->toDateString()])
        ->assertStatus(422)
        ->assertJsonPath('errors.period_to.0', 'There is no VAT balance to close.');

    $this->postJson('/api/v1/subscriber/treasury/period-lock', ['date' => $ctx['periodEnd']])->assertOk();
    $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => $ctx['periodEnd']])
        ->assertStatus(422)
        ->assertJsonPath('errors.period_to.0', 'Accounting period is locked until '.$ctx['periodEnd'].'.');

    $accountant = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'branch_accountant',
        'name' => 'محاسب فرع',
        'is_system' => false,
        'permissions' => ['settings.manage', 'journal.view'],
    ]);
    Sanctum::actingAs(User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['branch']->id,
        'role_id' => $accountant->id,
    ]), ['subscriber']);

    $this->postJson('/api/v1/subscriber/journal/vat-returns', ['period_to' => $ctx['periodEnd']])->assertForbidden();
});
