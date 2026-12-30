<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Today in B1: one 575 SAR sale paid by mada and one paid by card. B2 has no card sales.
 *
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, owner: User, today: string}
 */
function cardSettlementContext(bool $autoJournal = true): array
{
    $subscriber = $autoJournal
        ? Subscriber::factory()->active()->withAutoJournal()->create()
        : Subscriber::factory()->active()->create();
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
        'sku' => 'FR-CARD-1',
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

    foreach (['mada', 'card'] as $method) {
        test()->postJson('/api/v1/subscriber/sales', [
            'idempotency_key' => (string) Str::uuid(),
            'branch_id' => $branch->id,
            'lines' => [['product_id' => $product->id, 'qty' => 1]],
            'payments' => [['method' => $method, 'amount' => 57500, 'reference' => 'RRN-'.$method.'-001']],
        ])->assertCreated();
    }

    return [
        'subscriber' => $subscriber,
        'branch' => $branch,
        'otherBranch' => $otherBranch,
        'owner' => $owner,
        'today' => now('Asia/Riyadh')->toDateString(),
    ];
}

/**
 * @return array<string, int>
 */
function cardSettlementNetByCode(string $sourceType, int $sourceId): array
{
    $totals = [];

    JournalLine::query()
        ->with('account')
        ->whereHas('entry', fn ($query) => $query->where('source_type', $sourceType)->where('source_id', $sourceId))
        ->get()
        ->each(function (JournalLine $line) use (&$totals): void {
            $code = $line->account->code;
            $totals[$code] = ($totals[$code] ?? 0) + (int) $line->debit - (int) $line->credit;
        });

    return array_filter($totals, fn (int $net): bool => $net !== 0);
}

it('settles mada into the bank with the fee and its vat, then voids it', function () {
    $ctx = cardSettlementContext();

    $this->getJson('/api/v1/subscriber/treasury/card-settlements')
        ->assertOk()
        ->assertJsonPath('data.balances.0.branch_id', $ctx['branch']->id)
        ->assertJsonPath('data.balances.0.mada', 57500)
        ->assertJsonPath('data.balances.0.card', 57500)
        ->assertJsonPath('data.balances.1.mada', 0)
        ->assertJsonPath('data.totals.mada', 57500);

    $treasuryBefore = $this->getJson('/api/v1/subscriber/treasury')->assertOk()->json('data');

    $settlementId = $this->postJson('/api/v1/subscriber/treasury/card-settlements', [
        'branch_id' => $ctx['branch']->id,
        'settle_date' => $ctx['today'],
        'gross' => 57500,
        'fee' => 460,
        'fee_tax' => 69,
        'reference' => 'POS-7781',
    ])
        ->assertCreated()
        ->assertJsonPath('data.settlement.network', 'mada')
        ->assertJsonPath('data.settlement.network_label', 'مدى')
        ->assertJsonPath('data.settlement.net_to_bank', 56971)
        ->assertJsonPath('data.settlement.created_by.id', $ctx['owner']->id)
        ->json('data.settlement.id');

    expect(cardSettlementNetByCode('card_settlement', $settlementId))
        ->toEqual(['1120204' => 56971, '5130109' => 460, '1150202' => 69, '1120201' => -57500]);

    $this->getJson('/api/v1/subscriber/treasury')
        ->assertOk()
        ->assertJsonPath('data.cards.out', $treasuryBefore['cards']['out'] + 57500)
        ->assertJsonPath('data.bank.in', $treasuryBefore['bank']['in'] + 56971)
        ->assertJsonPath('data.card_settlements.0.id', $settlementId);

    $this->getJson('/api/v1/subscriber/treasury/card-settlements')
        ->assertOk()
        ->assertJsonPath('data.balances.0.mada', 0)
        ->assertJsonPath('data.balances.0.card', 57500)
        ->assertJsonPath('data.settlements.0.reference', 'POS-7781');

    $this->postJson('/api/v1/subscriber/treasury/card-settlements', [
        'branch_id' => $ctx['branch']->id,
        'settle_date' => $ctx['today'],
        'gross' => 100,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.gross.0', 'The settlement exceeds the branch mada balance of 0.00 SAR.');

    $this->postJson('/api/v1/subscriber/treasury/card-settlements/'.$settlementId.'/void', ['reason' => 'مبلغ خطأ'])
        ->assertOk()
        ->assertJsonPath('data.settlement.voided', true)
        ->assertJsonPath('data.settlement.void_reason', 'مبلغ خطأ')
        ->assertJsonPath('data.settlement.voided_by.id', $ctx['owner']->id);

    expect(cardSettlementNetByCode('card_settlement', $settlementId))->toBe([]);

    $this->getJson('/api/v1/subscriber/treasury')
        ->assertOk()
        ->assertJsonPath('data.cards.out', $treasuryBefore['cards']['out'])
        ->assertJsonPath('data.bank.in', $treasuryBefore['bank']['in']);
    $this->getJson('/api/v1/subscriber/treasury/card-settlements')->assertOk()->assertJsonPath('data.balances.0.mada', 57500);

    $this->postJson('/api/v1/subscriber/treasury/card-settlements/'.$settlementId.'/void', ['reason' => 'مرة تانية'])
        ->assertStatus(422)
        ->assertJsonPath('errors.settlement.0', 'This settlement is already voided.');
});

it('settles card sales against the visa account and guards the balance, dates, locks and branches', function () {
    $ctx = cardSettlementContext();
    $store = fn (array $data) => $this->postJson('/api/v1/subscriber/treasury/card-settlements', [
        'branch_id' => $ctx['branch']->id,
        'settle_date' => $ctx['today'],
        ...$data,
    ]);

    $cardId = $store(['network' => 'card', 'gross' => 50000, 'fee' => 1000, 'fee_tax' => 150])
        ->assertCreated()
        ->assertJsonPath('data.settlement.network_label', 'فيزا وماستركارد')
        ->json('data.settlement.id');

    expect(cardSettlementNetByCode('card_settlement', $cardId))
        ->toEqual(['1120204' => 48850, '5130109' => 1000, '1150202' => 150, '1120202' => -50000]);

    $store(['network' => 'card', 'gross' => 7501])
        ->assertStatus(422)
        ->assertJsonPath('errors.gross.0', 'The settlement exceeds the branch card balance of 75.00 SAR.');

    $store(['branch_id' => $ctx['otherBranch']->id, 'gross' => 100])
        ->assertStatus(422)
        ->assertJsonPath('errors.gross.0', 'The settlement exceeds the branch mada balance of 0.00 SAR.');

    $store(['settle_date' => now('Asia/Riyadh')->addDay()->toDateString(), 'gross' => 100])
        ->assertStatus(422)
        ->assertJsonPath('errors.settle_date.0', 'The settlement date cannot be in the future.');

    $store(['gross' => 100, 'fee' => 90, 'fee_tax' => 20])
        ->assertStatus(422)
        ->assertJsonPath('errors.fee.0', 'Fee and fee tax cannot exceed the gross amount.');

    $store(['settle_date' => now('Asia/Riyadh')->subDay()->toDateString(), 'gross' => 100])
        ->assertStatus(422)
        ->assertJsonPath('errors.gross.0', 'The settlement exceeds the branch mada balance of 0.00 SAR.');

    $this->postJson('/api/v1/subscriber/treasury/period-lock', ['date' => $ctx['today']])->assertOk();
    $store(['gross' => 100])
        ->assertStatus(422)
        ->assertJsonPath('errors.settle_date.0', 'Accounting period is locked until '.$ctx['today'].'.');
    $this->postJson('/api/v1/subscriber/treasury/card-settlements/'.$cardId.'/void', ['reason' => 'خطأ'])
        ->assertStatus(422)
        ->assertJsonPath('errors.settlement.0', 'Accounting period is locked until '.$ctx['today'].'.');

    $cashier = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'branch_treasurer',
        'name' => 'أمين خزينة فرع',
        'is_system' => false,
        'permissions' => ['treasury.view', 'treasury.manage'],
    ]);
    $branchTreasurer = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['otherBranch']->id,
        'role_id' => $cashier->id,
    ]);
    Sanctum::actingAs($branchTreasurer, ['subscriber']);

    $this->getJson('/api/v1/subscriber/treasury/card-settlements')->assertForbidden();
    $cashier->forceFill(['permissions' => ['treasury.view', 'purchases.pay', 'reports.profit']])->save();
    Sanctum::actingAs($branchTreasurer->fresh(), ['subscriber']);

    $store(['gross' => 100])
        ->assertForbidden()
        ->assertJsonPath('message', 'You do not have access to this branch.');
    $this->postJson('/api/v1/subscriber/treasury/card-settlements/'.$cardId.'/void', ['reason' => 'خطأ'])->assertNotFound();

    $this->getJson('/api/v1/subscriber/treasury/card-settlements')
        ->assertOk()
        ->assertJsonCount(1, 'data.balances')
        ->assertJsonPath('data.balances.0.branch_id', $ctx['otherBranch']->id)
        ->assertJsonCount(0, 'data.settlements');
});

it('opens mada and card balances on their own accounts when auto journal starts', function () {
    $ctx = cardSettlementContext(autoJournal: false);

    $this->postJson('/api/v1/subscriber/treasury/card-settlements', [
        'branch_id' => $ctx['branch']->id,
        'settle_date' => $ctx['today'],
        'gross' => 20000,
    ])->assertCreated();

    $accounts = collect($this->getJson('/api/v1/subscriber/journal/accounts')->assertOk()->json('data.accounts'))->keyBy('code');
    expect($accounts['1120201']['operational'])->toBe(37500)
        ->and($accounts['1120202']['operational'])->toBe(57500);

    $this->postJson('/api/v1/subscriber/journal/auto/start')->assertOk();

    expect(cardSettlementNetByCode('opening', $ctx['branch']->id))
        ->toMatchArray(['1120201' => 37500, '1120202' => 57500]);
});

/**
 * @param  array{subscriber: Subscriber, branch: Branch}  $ctx
 * @param  array<string, mixed>  $payment
 */
function sellFrameWith(array $ctx, array $payment): TestResponse
{
    return test()->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $ctx['branch']->id,
        'lines' => [['product_id' => Product::query()->where('subscriber_id', $ctx['subscriber']->id)->value('id'), 'qty' => 1]],
        'payments' => [['amount' => 57500, ...$payment]],
    ]);
}

it('posts each payment method to its own account, including payloads of older screens', function (array $payment, string $method, string $account) {
    $ctx = cardSettlementContext();

    sellFrameWith($ctx, $payment)->assertCreated();

    $saved = Payment::query()->latest('id')->firstOrFail();

    expect($saved->method->value)->toBe($method)
        ->and(cardSettlementNetByCode('invoice', $saved->invoice_id)[$account] ?? 0)->toBe(57500)
        ->and(cardSettlementNetByCode('invoice', $saved->invoice_id))->when(
            $account !== '1120204',
            fn ($totals) => $totals->not->toHaveKey('1120204'),
        );
})->with([
    'mada' => [['method' => 'mada', 'reference' => '418273'], 'mada', '1120201'],
    'visa' => [['method' => 'card', 'reference' => '418273'], 'card', '1120202'],
    'transfer' => [['method' => 'transfer', 'reference' => 'TRX-1'], 'transfer', '1120204'],
    'tamara' => [['method' => 'tamara', 'reference' => 'TAM-1'], 'tamara', '1176'],
    'tabby' => [['method' => 'tabby', 'reference' => 'TAB-1'], 'tabby', '1176'],
    'old mada' => [['method' => 'card', 'reference' => '418273', 'meta' => ['provider' => 'mada']], 'mada', '1120201'],
    'old tamara' => [['method' => 'transfer', 'reference' => 'TAM-2', 'meta' => ['provider' => 'tamara']], 'tamara', '1176'],
    'old tabby' => [['method' => 'card', 'reference' => 'TAB-222', 'meta' => ['provider' => 'tabby']], 'tabby', '1176'],
]);

it('requires the installment order number', function (string $method) {
    $ctx = cardSettlementContext();

    sellFrameWith($ctx, ['method' => $method])
        ->assertStatus(422)
        ->assertJsonPath('errors', ['payments.0.reference' => ['The installment order number is required.']]);
})->with(['tamara', 'tabby']);

it('settles an installment provider up to what it owes the branch and gives it back on void', function () {
    $ctx = cardSettlementContext();
    sellFrameWith($ctx, ['method' => 'tamara', 'reference' => 'TAM-1'])->assertCreated();
    $settle = fn (array $data = []) => $this->postJson('/api/v1/subscriber/treasury/provider-settlements', [
        'branch_id' => $ctx['branch']->id,
        'provider' => 'tamara',
        'settle_date' => $ctx['today'],
        'gross' => 57500,
        ...$data,
    ]);

    $before = $this->getJson('/api/v1/subscriber/treasury')
        ->assertOk()
        ->assertJsonPath('data.providers.in', 57500)
        ->assertJsonPath('data.provider_balances.0', ['branch_id' => $ctx['branch']->id, 'name' => $ctx['branch']->name, 'tamara' => 57500, 'tabby' => 0])
        ->assertJsonPath('data.provider_balances.1.tamara', 0)
        ->json('data');

    $settle(['gross' => 57501])
        ->assertStatus(422)
        ->assertJsonPath('errors.gross.0', 'The settlement exceeds the branch tamara balance of 575.00 SAR.');
    $settle(['provider' => 'tabby', 'gross' => 100])
        ->assertStatus(422)
        ->assertJsonPath('errors.gross.0', 'The settlement exceeds the branch tabby balance of 0.00 SAR.');
    $settle(['branch_id' => $ctx['otherBranch']->id])->assertStatus(422)->assertJsonValidationErrors('gross');
    $settle(['settle_date' => now('Asia/Riyadh')->subDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('gross');
    $settle(['settle_date' => now('Asia/Riyadh')->addDay()->toDateString()])
        ->assertStatus(422)
        ->assertJsonPath('errors.settle_date.0', 'The settlement date cannot be in the future.');

    $id = $settle(['fee' => 3000, 'fee_tax' => 450])->assertCreated()->json('data.settlement.id');

    expect(cardSettlementNetByCode('provider_settlement', $id))
        ->toMatchArray(['1120204' => 54050, '1176' => -57500]);
    $settle(['gross' => 1])->assertStatus(422);
    $this->getJson('/api/v1/subscriber/treasury')
        ->assertOk()
        ->assertJsonPath('data.providers.closing', 0)
        ->assertJsonPath('data.bank.in', $before['bank']['in'] + 54050)
        ->assertJsonPath('data.provider_balances.0.tamara', 0);

    $this->postJson('/api/v1/subscriber/treasury/provider-settlements/'.$id.'/void', ['reason' => 'خطأ'])->assertOk();
    $this->getJson('/api/v1/subscriber/treasury')->assertOk()->assertJsonPath('data.provider_balances.0.tamara', 57500);
});

it('returns an installment sale to the provider and not to the bank', function () {
    $ctx = cardSettlementContext();
    sellFrameWith($ctx, ['method' => 'tabby', 'reference' => 'TAB-1'])->assertCreated();
    $sale = Payment::query()->latest('id')->firstOrFail()->invoice;

    $creditId = $this->postJson('/api/v1/subscriber/invoices/'.$sale->id.'/credit-notes', [
        'reason' => 'changed_mind',
        'refund_method' => 'original',
        'lines' => [['invoice_line_id' => $sale->lines()->value('id'), 'qty' => 1]],
    ])->assertCreated()->json('data.invoice.id');

    expect(cardSettlementNetByCode('invoice', $creditId)['1176'])->toBe(-57500);
    $this->getJson('/api/v1/subscriber/treasury')->assertOk()->assertJsonPath('data.provider_balances.0.tabby', 0);
});

it('opens the installment balance on its own account when auto journal starts', function () {
    $ctx = cardSettlementContext(autoJournal: false);
    sellFrameWith($ctx, ['method' => 'tabby', 'reference' => 'TAB-1'])->assertCreated();

    $accounts = collect($this->getJson('/api/v1/subscriber/journal/accounts')->assertOk()->json('data.accounts'))->keyBy('code');
    expect($accounts['1176']['operational'])->toBe(57500);

    $this->postJson('/api/v1/subscriber/journal/auto/start')->assertOk();

    expect(cardSettlementNetByCode('opening', $ctx['branch']->id))->toMatchArray(['1176' => 57500, '1120201' => 57500]);
});
