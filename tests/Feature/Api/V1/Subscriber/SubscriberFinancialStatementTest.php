<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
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
 * Opening entry last month (cash 1,000 + inventory 2,000 against capital), then this month
 * a 575 SAR cash sale costing 200 in B1 and a 100 SAR cash rent expense in B2.
 *
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, owner: User, monthStart: string, today: string}
 */
function financialStatementContext(): array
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
        'sku' => 'FR-FS-1',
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

    test()->getJson('/api/v1/subscriber/journal/accounts')->assertOk();

    test()->postJson('/api/v1/subscriber/journal/entries', [
        'branch_id' => $branch->id,
        'entry_date' => now('Asia/Riyadh')->subMonthNoOverflow()->startOfMonth()->toDateString(),
        'notes' => 'افتتاحي',
        'lines' => [
            ['account_id' => financialStatementAccountId($subscriber, '1110'), 'debit' => 100000],
            ['account_id' => financialStatementAccountId($subscriber, '1160'), 'debit' => 200000],
            ['account_id' => financialStatementAccountId($subscriber, '3100'), 'credit' => 300000],
        ],
    ])->assertCreated();

    test()->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 57500]],
    ])->assertCreated();

    test()->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $otherBranch->id,
        'expense_date' => now('Asia/Riyadh')->toDateString(),
        'category' => 'rent',
        'amount' => 10000,
        'method' => 'cash',
    ])->assertCreated();

    return [
        'subscriber' => $subscriber,
        'branch' => $branch,
        'otherBranch' => $otherBranch,
        'owner' => $owner,
        'monthStart' => now('Asia/Riyadh')->startOfMonth()->toDateString(),
        'today' => now('Asia/Riyadh')->toDateString(),
    ];
}

function financialStatementAccountId(Subscriber $subscriber, string $code): int
{
    return (int) LedgerAccount::query()
        ->where('subscriber_id', $subscriber->id)
        ->where('code', $code)
        ->value('id');
}

it('builds a balanced trial balance with opening, period and closing columns', function () {
    $ctx = financialStatementContext();

    $response = $this->getJson('/api/v1/subscriber/journal/statements/trial-balance?from='.$ctx['monthStart'].'&to='.$ctx['today'])
        ->assertOk()
        ->assertJsonPath('data.statement', 'trial-balance')
        ->assertJsonPath('data.from', $ctx['monthStart'])
        ->assertJsonPath('data.auto_journal_started', true)
        ->assertJsonPath('data.balanced', true)
        ->assertJsonPath('data.totals', [
            'opening_debit' => 300000,
            'opening_credit' => 300000,
            'period_debit' => 87500,
            'period_credit' => 87500,
            'closing_debit' => 357500,
            'closing_credit' => 357500,
        ]);

    $rows = collect($response->json('data.rows'))->keyBy('code');

    expect($rows['1110'])->toMatchArray([
        'opening_debit' => 100000,
        'period_debit' => 57500,
        'period_credit' => 10000,
        'closing_debit' => 147500,
        'closing_credit' => 0,
        'depth' => 2,
    ])
        ->and($rows['3100'])->toMatchArray(['opening_credit' => 300000, 'closing_credit' => 300000])
        ->and($rows['4100'])->toMatchArray(['opening_credit' => 0, 'period_credit' => 50000, 'closing_credit' => 50000])
        ->and($rows['1'])->toMatchArray([
            'group' => true,
            'depth' => 0,
            'opening_debit' => 300000,
            'period_debit' => 57500,
            'period_credit' => 30000,
            'closing_debit' => 327500,
        ])
        ->and($rows->has('1120204'))->toBeFalse();

    $withZero = $this->getJson('/api/v1/subscriber/journal/statements/trial-balance?include_zero=1&from='.$ctx['monthStart'])
        ->assertOk()
        ->json('data.rows');

    expect(collect($withZero)->pluck('code'))->toContain('1120204');
});

it('builds the income statement for the company and per branch', function () {
    $ctx = financialStatementContext();

    $this->getJson('/api/v1/subscriber/journal/statements/income-statement?from='.$ctx['monthStart'].'&to='.$ctx['today'])
        ->assertOk()
        ->assertJsonPath('data.revenue.total', 50000)
        ->assertJsonPath('data.revenue.lines.0.code', '4100')
        ->assertJsonPath('data.cost_of_sales.total', 20000)
        ->assertJsonPath('data.cost_of_sales.lines.0.code', '5010')
        ->assertJsonPath('data.gross_profit', 30000)
        ->assertJsonPath('data.expenses.total', 10000)
        ->assertJsonPath('data.expenses.lines.0.code', '5120')
        ->assertJsonPath('data.net_profit', 20000);

    $this->getJson('/api/v1/subscriber/journal/statements/income-statement?from='.$ctx['monthStart'].'&branch_id='.$ctx['otherBranch']->id)
        ->assertOk()
        ->assertJsonPath('data.branch_ids', [$ctx['otherBranch']->id])
        ->assertJsonPath('data.revenue.total', 0)
        ->assertJsonPath('data.expenses.total', 10000)
        ->assertJsonPath('data.net_profit', -10000);
});

it('builds a balanced balance sheet with unclosed earnings and skips voided entries', function () {
    $ctx = financialStatementContext();

    $voidedId = $this->postJson('/api/v1/subscriber/journal/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $ctx['today'],
        'lines' => [
            ['account_id' => financialStatementAccountId($ctx['subscriber'], '5150'), 'debit' => 5000],
            ['account_id' => financialStatementAccountId($ctx['subscriber'], '1110'), 'credit' => 5000],
        ],
    ])->assertCreated()->json('data.entry.id');
    $this->postJson('/api/v1/subscriber/journal/entries/'.$voidedId.'/void', ['reason' => 'خطأ'])->assertOk();

    $response = $this->getJson('/api/v1/subscriber/journal/statements/balance-sheet?as_of='.$ctx['today'])
        ->assertOk()
        ->assertJsonPath('data.as_of', $ctx['today'])
        ->assertJsonPath('data.assets.total', 327500)
        ->assertJsonPath('data.liabilities.total', 7500)
        ->assertJsonPath('data.equity.unclosed_earnings', 20000)
        ->assertJsonPath('data.equity.total', 320000)
        ->assertJsonPath('data.total_liabilities_and_equity', 327500)
        ->assertJsonPath('data.difference', 0)
        ->assertJsonPath('data.balanced', true);

    expect(collect($response->json('data.assets.lines'))->pluck('amount', 'code')->all())->toEqual([
        '1110' => 147500,
        '1160' => 180000,
    ])
        ->and($response->json('data.assets.lines.0.parent_code'))->toBe('11');

    $this->getJson('/api/v1/subscriber/journal/statements/balance-sheet?as_of='.now('Asia/Riyadh')->subMonthNoOverflow()->endOfMonth()->toDateString())
        ->assertOk()
        ->assertJsonPath('data.assets.total', 300000)
        ->assertJsonPath('data.equity.unclosed_earnings', 0)
        ->assertJsonPath('data.balanced', true);
});

it('exports statements as csv in riyals', function () {
    $ctx = financialStatementContext();

    $trialBalance = $this->get('/api/v1/subscriber/journal/statements/trial-balance/export?from='.$ctx['monthStart'].'&to='.$ctx['today']);
    $trialBalance->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

    expect($trialBalance->streamedContent())
        ->toContain('ميزان المراجعة')
        ->toContain('1110,')
        ->toContain('1475.00')
        ->toContain('3575.00');

    $income = $this->get('/api/v1/subscriber/journal/statements/income-statement/export?from='.$ctx['monthStart']);
    $income->assertOk();
    expect($income->streamedContent())->toContain('"صافي الربح",200.00');

    $balanceSheet = $this->get('/api/v1/subscriber/journal/statements/balance-sheet/export');
    $balanceSheet->assertOk();
    expect($balanceSheet->streamedContent())->toContain('"إجمالي الأصول",3275.00');
});

it('guards statements by permission, branch and statement name', function () {
    $ctx = financialStatementContext();

    $foreignBranch = Branch::factory()->create();
    $this->getJson('/api/v1/subscriber/journal/statements/trial-balance?branch_id='.$foreignBranch->id)
        ->assertStatus(422)
        ->assertJsonValidationErrors('branch_id');

    $this->getJson('/api/v1/subscriber/journal/statements/cash-flow')->assertNotFound();

    $cashier = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'cashier_only',
        'name' => 'بيع فقط',
        'is_system' => false,
        'permissions' => ['pos.sell'],
    ]);
    $ctx['owner']->update(['role_id' => $cashier->id]);

    $this->getJson('/api/v1/subscriber/journal/statements/income-statement')->assertForbidden();
});
