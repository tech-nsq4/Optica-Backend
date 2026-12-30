<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\PayrollRun;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Last month: Ali (B1, 5,000 SAR salary, 2%) sold 500 SAR net in B1 and took a 1,000 SAR cash advance in B1.
 * Sara works in B2 on a 4,000 SAR salary.
 *
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, owner: User, ali: User, sara: User, month: string}
 */
function payrollContext(): array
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
    $ali = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'علي البائع',
        'all_branches' => false,
        'default_branch_id' => $branch->id,
        'commission_rate' => 2,
        'salary' => 500000,
    ]);
    $ali->branches()->sync([$branch->id]);
    $sara = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'سارة',
        'all_branches' => false,
        'default_branch_id' => $otherBranch->id,
        'salary' => 400000,
    ]);
    $sara->branches()->sync([$otherBranch->id]);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
        'price' => 50000,
        'cost' => 20000,
        'track_stock' => false,
        'made_to_order' => false,
        'vat_category' => VatCategory::Standard,
    ]);

    Sanctum::actingAs($owner, ['subscriber']);
    $lastMonth = now('Asia/Riyadh')->subMonthNoOverflow()->startOfMonth()->addDays(14)->setTime(12, 0);

    test()->travelTo($lastMonth);

    test()->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'salesperson_id' => $ali->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 57500]],
    ])->assertCreated()->assertJsonPath('data.invoice.commission_amount', 1000);

    test()->postJson('/api/v1/subscriber/payroll/advances', [
        'branch_id' => $branch->id,
        'user_id' => $ali->id,
        'advance_date' => $lastMonth->toDateString(),
        'amount' => 100000,
        'account' => 'cash',
        'notes' => 'سلفة شخصية',
    ])->assertCreated();

    test()->travelBack();

    return [
        'subscriber' => $subscriber,
        'branch' => $branch,
        'otherBranch' => $otherBranch,
        'owner' => $owner,
        'ali' => $ali,
        'sara' => $sara,
        'month' => $lastMonth->format('Y-m'),
    ];
}

/**
 * @return array<string, int>
 */
function payrollNetByCode(string $sourceType, int $sourceId): array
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

it('accrues salary and commission less the advance, pays it and cancels it', function () {
    $ctx = payrollContext();
    $url = '/api/v1/subscriber/payroll';

    $this->getJson($url.'/preview?branch_id='.$ctx['branch']->id.'&month='.$ctx['month'])
        ->assertOk()
        ->assertJsonCount(1, 'data.lines')
        ->assertJsonPath('data.lines.0.user_id', $ctx['ali']->id)
        ->assertJsonPath('data.lines.0.salary', 500000)
        ->assertJsonPath('data.lines.0.commission', 1000)
        ->assertJsonPath('data.lines.0.advance_balance', 100000)
        ->assertJsonPath('data.lines.0.advance_deduction', 100000)
        ->assertJsonPath('data.lines.0.net', 401000)
        ->assertJsonPath('data.totals.net', 401000);

    $runId = $this->postJson($url, [
        'branch_id' => $ctx['branch']->id,
        'month' => $ctx['month'],
        'lines' => [['user_id' => $ctx['ali']->id, 'advance_deduction' => 60000]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.payroll.status', 'accrued')
        ->assertJsonPath('data.payroll.total_salary', 500000)
        ->assertJsonPath('data.payroll.total_commission', 1000)
        ->assertJsonPath('data.payroll.total_deduction', 60000)
        ->assertJsonPath('data.payroll.total_net', 441000)
        ->assertJsonPath('data.payroll.lines.0.name', 'علي البائع')
        ->json('data.payroll.id');

    expect(payrollNetByCode('payroll', $runId))
        ->toEqual(['5110' => 500000, '5112' => 1000, '1140' => -60000, '2120' => -441000]);

    $this->postJson($url, ['branch_id' => $ctx['branch']->id, 'month' => $ctx['month']])
        ->assertStatus(422)
        ->assertJsonPath('errors.month.0', 'Payroll for '.$ctx['month'].' is already recorded for this branch.');

    $this->getJson($url.'/advances?user_id='.$ctx['ali']->id)
        ->assertOk()
        ->assertJsonPath('data.balances.0.advanced', 100000)
        ->assertJsonPath('data.balances.0.deducted', 60000)
        ->assertJsonPath('data.balances.0.balance', 40000);

    $advanceId = $this->getJson($url.'/advances')->json('data.advances.0.id');
    $this->postJson($url.'/advances/'.$advanceId.'/void', ['reason' => 'خطأ'])
        ->assertStatus(422)
        ->assertJsonPath('errors.advance.0', 'This advance has already been deducted in a payroll.');

    $bankOut = $this->getJson('/api/v1/subscriber/treasury')->json('data.bank.out');

    $this->postJson($url.'/'.$runId.'/pay', ['account' => 'bank', 'paid_at' => now('Asia/Riyadh')->toDateString(), 'reference' => 'WPS-12'])
        ->assertOk()
        ->assertJsonPath('data.payroll.status', 'paid')
        ->assertJsonPath('data.payroll.payment_account', 'bank')
        ->assertJsonPath('data.payroll.paid_by.id', $ctx['owner']->id);

    expect(payrollNetByCode('payroll_payment', $runId))->toEqual(['2120' => 441000, '1120204' => -441000]);
    $this->getJson('/api/v1/subscriber/treasury')->assertJsonPath('data.bank.out', $bankOut + 441000);

    $this->postJson($url.'/'.$runId.'/pay', ['account' => 'bank', 'paid_at' => now('Asia/Riyadh')->toDateString()])
        ->assertStatus(422)
        ->assertJsonPath('errors.payroll.0', 'Only an accrued, unpaid payroll can be paid.');

    $this->postJson($url.'/'.$runId.'/cancel', ['reason' => 'خطأ في العمولة'])
        ->assertOk()
        ->assertJsonPath('data.payroll.status', 'cancelled')
        ->assertJsonPath('data.payroll.cancel_reason', 'خطأ في العمولة');

    expect(payrollNetByCode('payroll', $runId))->toBe([])
        ->and(payrollNetByCode('payroll_payment', $runId))->toBe([]);
    $this->getJson('/api/v1/subscriber/treasury')->assertJsonPath('data.bank.out', $bankOut);
    $this->getJson($url.'/advances?user_id='.$ctx['ali']->id)->assertJsonPath('data.balances.0.balance', 100000);

    $this->postJson($url, ['branch_id' => $ctx['branch']->id, 'month' => $ctx['month']])
        ->assertCreated()
        ->assertJsonPath('data.payroll.total_net', 401000);

    $this->getJson($url)
        ->assertOk()
        ->assertJsonCount(2, 'data.payrolls')
        ->assertJsonPath('data.payrolls.0.status', 'accrued');
});

it('records employee advances through the treasury and voids them', function () {
    $ctx = payrollContext();

    $advanceId = $this->postJson('/api/v1/subscriber/payroll/advances', [
        'branch_id' => $ctx['otherBranch']->id,
        'user_id' => $ctx['sara']->id,
        'advance_date' => now('Asia/Riyadh')->toDateString(),
        'amount' => 50000,
        'account' => 'bank',
    ])
        ->assertCreated()
        ->assertJsonPath('data.advance.employee.name', 'سارة')
        ->json('data.advance.id');

    expect(payrollNetByCode('employee_advance', $advanceId))->toEqual(['1140' => 50000, '1120204' => -50000]);
    $this->getJson('/api/v1/subscriber/treasury?branch_id='.$ctx['otherBranch']->id)->assertJsonPath('data.bank.out', 50000);

    $this->postJson('/api/v1/subscriber/payroll/advances', [
        'branch_id' => $ctx['otherBranch']->id,
        'user_id' => $ctx['sara']->id,
        'advance_date' => now('Asia/Riyadh')->addDay()->toDateString(),
        'amount' => 100,
        'account' => 'cash',
    ])->assertStatus(422)->assertJsonPath('errors.advance_date.0', 'The date cannot be in the future.');

    $this->postJson('/api/v1/subscriber/payroll/advances/'.$advanceId.'/void', ['reason' => 'اترجعت'])
        ->assertOk()
        ->assertJsonPath('data.advance.voided', true)
        ->assertJsonPath('data.advance.voided_by.id', $ctx['owner']->id);

    expect(payrollNetByCode('employee_advance', $advanceId))->toBe([]);
    $this->getJson('/api/v1/subscriber/treasury?branch_id='.$ctx['otherBranch']->id)->assertJsonPath('data.bank.out', 0);
    $this->postJson('/api/v1/subscriber/payroll/advances/'.$advanceId.'/void', ['reason' => 'تاني'])
        ->assertStatus(422)
        ->assertJsonPath('errors.advance.0', 'This advance is already voided.');
});

it('guards the payroll month, lines, payment date, locks and branch access', function () {
    $ctx = payrollContext();
    $url = '/api/v1/subscriber/payroll';
    $b2 = $ctx['otherBranch']->id;

    $this->postJson($url, ['branch_id' => $b2, 'month' => now('Asia/Riyadh')->addMonthNoOverflow()->format('Y-m')])
        ->assertStatus(422)
        ->assertJsonPath('errors.month.0', 'The payroll month has not ended yet.');

    $this->travelTo(now('Asia/Riyadh')->startOfMonth()->addDays(9)->setTime(12, 0));
    $this->postJson($url, ['branch_id' => $b2, 'month' => now('Asia/Riyadh')->format('Y-m')])
        ->assertStatus(422)
        ->assertJsonPath('errors.month.0', 'Payroll for the current month can be recorded from day 25.');
    $this->travelBack();

    $this->postJson($url, ['branch_id' => $b2, 'month' => $ctx['month'], 'lines' => [['user_id' => $ctx['sara']->id, 'salary' => 0]]])
        ->assertStatus(422)
        ->assertJsonPath('errors.month.0', 'There are no salaries or commissions to record for this month.');

    $this->postJson($url, ['branch_id' => $b2, 'month' => $ctx['month'], 'lines' => [['user_id' => $ctx['ali']->id, 'salary' => 1000]]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['lines.0.user_id' => 'The employee is not part of this payroll.']);

    $this->postJson($url, ['branch_id' => $ctx['branch']->id, 'month' => $ctx['month'], 'lines' => [['user_id' => $ctx['ali']->id, 'advance_deduction' => 100001]]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['lines.0.advance_deduction' => 'The deduction exceeds the advance balance of علي البائع.']);

    $runId = $this->postJson($url, ['branch_id' => $b2, 'month' => $ctx['month']])
        ->assertCreated()
        ->assertJsonPath('data.payroll.total_net', 400000)
        ->assertJsonPath('data.payroll.lines.0.user_id', $ctx['sara']->id)
        ->json('data.payroll.id');

    $periodTo = now('Asia/Riyadh')->subMonthNoOverflow()->endOfMonth()->toDateString();
    $this->postJson($url.'/'.$runId.'/pay', ['account' => 'cash', 'paid_at' => now('Asia/Riyadh')->subMonthNoOverflow()->startOfMonth()->toDateString()])
        ->assertStatus(422)
        ->assertJsonPath('errors.paid_at.0', 'The payment date cannot be before day 25 of the payroll month.');

    $this->postJson('/api/v1/subscriber/treasury/period-lock', ['date' => $periodTo])->assertOk();
    $this->postJson($url.'/'.$runId.'/cancel')
        ->assertStatus(422)
        ->assertJsonPath('errors.payroll.0', 'Accounting period is locked until '.$periodTo.'.');
    $this->postJson($url, ['branch_id' => $ctx['branch']->id, 'month' => $ctx['month']])
        ->assertStatus(422)
        ->assertJsonPath('errors.month.0', 'Accounting period is locked until '.$periodTo.'.');

    $accountant = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'branch_payroll',
        'name' => 'رواتب فرع',
        'is_system' => false,
        'permissions' => ['purchases.pay', 'reports.profit'],
    ]);
    $branchAccountant = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['branch']->id,
        'role_id' => $accountant->id,
    ]);
    Sanctum::actingAs($branchAccountant, ['subscriber']);

    $this->getJson($url.'/preview?branch_id='.$b2.'&month='.$ctx['month'])->assertForbidden();
    $this->postJson($url.'/'.$runId.'/pay', ['account' => 'cash', 'paid_at' => now('Asia/Riyadh')->toDateString()])->assertNotFound();
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.payrolls');

    $accountant->forceFill(['permissions' => ['purchases.pay', 'expenses.view', 'expenses.manage']])->save();
    Sanctum::actingAs($branchAccountant->fresh(), ['subscriber']);
    $this->getJson($url)->assertForbidden();
});

it('records the current month from day 25 and carries later commissions into the next payroll', function () {
    $ctx = payrollContext();
    $url = '/api/v1/subscriber/payroll';
    $month = Carbon::createFromFormat('!Y-m', $ctx['month'], 'Asia/Riyadh');
    $product = Product::query()->where('subscriber_id', $ctx['subscriber']->id)->firstOrFail();
    $sell = fn () => $this->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $ctx['branch']->id,
        'salesperson_id' => $ctx['ali']->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'payments' => [['method' => 'cash', 'amount' => 57500]],
    ])->assertCreated();

    $this->travelTo($month->copy()->day(24)->setTime(12, 0));
    $this->getJson($url.'/preview?branch_id='.$ctx['branch']->id.'&month='.$ctx['month'])
        ->assertStatus(422)
        ->assertJsonPath('errors.month.0', 'Payroll for the current month can be recorded from day 25.');

    $this->travelTo($month->copy()->day(26)->setTime(10, 0));
    $sell();

    $runId = $this->postJson($url, ['branch_id' => $ctx['branch']->id, 'month' => $ctx['month']])
        ->assertCreated()
        ->assertJsonPath('data.payroll.period_to', $month->copy()->endOfMonth()->toDateString())
        ->assertJsonPath('data.payroll.total_commission', 2000)
        ->json('data.payroll.id');

    expect(PayrollRun::query()->find($runId)->commission_through)->not->toBeNull();

    $this->travelTo($month->copy()->day(28)->setTime(18, 0));
    $sell();

    $this->postJson($url.'/'.$runId.'/pay', ['account' => 'cash', 'paid_at' => $month->copy()->day(24)->toDateString()])
        ->assertStatus(422)
        ->assertJsonPath('errors.paid_at.0', 'The payment date cannot be before day 25 of the payroll month.');
    $this->postJson($url.'/'.$runId.'/pay', ['account' => 'cash', 'paid_at' => $month->copy()->day(27)->toDateString()])
        ->assertOk()
        ->assertJsonPath('data.payroll.status', 'paid');

    $this->travelTo($month->copy()->addMonthNoOverflow()->day(26)->setTime(9, 0));
    $this->getJson($url.'/preview?branch_id='.$ctx['branch']->id.'&month='.$month->copy()->addMonthNoOverflow()->format('Y-m'))
        ->assertOk()
        ->assertJsonPath('data.lines.0.user_id', $ctx['ali']->id)
        ->assertJsonPath('data.lines.0.commission', 1000);
    $this->travelBack();
});

it('accrues an early payroll on the recording day so paying it never leaves a negative liability', function () {
    $ctx = payrollContext();
    $url = '/api/v1/subscriber/payroll';
    $month = Carbon::createFromFormat('!Y-m', $ctx['month'], 'Asia/Riyadh');
    $recordedOn = $month->copy()->day(26)->toDateString();
    $entryDate = fn (string $source, int $runId): string => Carbon::parse(
        JournalEntry::query()->where('source_type', $source)->where('source_id', $runId)->value('entry_date'),
    )->toDateString();

    $this->travelTo($month->copy()->day(26)->setTime(23, 30));
    $this->getJson($url.'/preview?branch_id='.$ctx['branch']->id.'&month='.$ctx['month'])
        ->assertOk()
        ->assertJsonPath('data.accrual_date', $recordedOn)
        ->assertJsonPath('data.commission_from', $month->toDateString());

    $runId = $this->postJson($url, ['branch_id' => $ctx['branch']->id, 'month' => $ctx['month']])
        ->assertCreated()
        ->assertJsonPath('data.payroll.accrual_date', $recordedOn)
        ->json('data.payroll.id');
    $this->postJson($url.'/'.$runId.'/pay', ['account' => 'bank', 'paid_at' => $recordedOn])->assertOk();

    expect($entryDate('payroll', $runId))->toBe($recordedOn)
        ->and($entryDate('payroll_payment', $runId))->toBe($recordedOn);

    $this->travelTo($month->copy()->day(27)->setTime(12, 0));
    $this->postJson('/api/v1/subscriber/treasury/period-lock', ['date' => $recordedOn])->assertOk();
    $this->postJson($url.'/'.$runId.'/cancel')
        ->assertStatus(422)
        ->assertJsonPath('errors.payroll.0', 'Accounting period is locked until '.$recordedOn.'.');
    $this->travelBack();
});

it('accrues a payroll recorded after month end on the last day of the month', function () {
    $ctx = payrollContext();
    $monthEnd = Carbon::createFromFormat('!Y-m', $ctx['month'], 'Asia/Riyadh')->endOfMonth()->toDateString();

    $runId = $this->postJson('/api/v1/subscriber/payroll', ['branch_id' => $ctx['branch']->id, 'month' => $ctx['month']])
        ->assertCreated()
        ->assertJsonPath('data.payroll.accrual_date', $monthEnd)
        ->assertJsonPath('data.payroll.commission_through', null)
        ->json('data.payroll.id');

    $entry = JournalEntry::query()->where('source_type', 'payroll')->where('source_id', $runId)->firstOrFail();
    expect(Carbon::parse($entry->entry_date)->toDateString())->toBe($monthEnd);
});

it('keeps an early payroll while the next one includes its carried commissions', function () {
    $ctx = payrollContext();
    $url = '/api/v1/subscriber/payroll';
    $month = Carbon::createFromFormat('!Y-m', $ctx['month'], 'Asia/Riyadh');
    $nextMonth = $month->copy()->addMonthNoOverflow();
    $record = fn (string $month): int => $this->postJson($url, ['branch_id' => $ctx['branch']->id, 'month' => $month])
        ->assertCreated()
        ->json('data.payroll.id');

    $this->travelTo($month->copy()->day(26)->setTime(10, 0));
    $earlyId = $record($ctx['month']);

    $this->travelTo($nextMonth->copy()->day(26)->setTime(10, 0));
    $this->getJson($url.'/preview?branch_id='.$ctx['branch']->id.'&month='.$nextMonth->format('Y-m'))
        ->assertOk()
        ->assertJsonPath('data.commission_from', $month->copy()->day(26)->toDateString());
    $nextId = $record($nextMonth->format('Y-m'));

    $this->postJson($url.'/'.$earlyId.'/cancel')
        ->assertStatus(422)
        ->assertJsonPath('errors.payroll.0', 'Cancel the payroll of '.$nextMonth->format('Y-m').' first; it includes commissions carried over from this month.');

    $this->postJson($url.'/'.$nextId.'/cancel')->assertOk();
    $this->postJson($url.'/'.$earlyId.'/cancel')->assertOk();
    $this->travelBack();
});

it('reverses an accrual dated later in the month on its own date', function () {
    $ctx = payrollContext();
    $month = Carbon::createFromFormat('!Y-m', $ctx['month'], 'Asia/Riyadh');
    $monthEnd = $month->copy()->endOfMonth()->toDateString();

    $this->travelTo($month->copy()->day(26)->setTime(10, 0));
    $runId = $this->postJson('/api/v1/subscriber/payroll', ['branch_id' => $ctx['branch']->id, 'month' => $ctx['month']])
        ->assertCreated()
        ->json('data.payroll.id');
    $accrual = JournalEntry::query()->where('source_type', 'payroll')->where('source_id', $runId)->firstOrFail();
    $accrual->forceFill(['entry_date' => $monthEnd])->save();

    $this->postJson('/api/v1/subscriber/payroll/'.$runId.'/cancel')->assertOk();

    $reversal = JournalEntry::query()->where('reverses_entry_id', $accrual->id)->firstOrFail();
    expect(Carbon::parse($reversal->entry_date)->toDateString())->toBe($monthEnd);
    $this->travelBack();
});

it('stores the monthly salary on the team member', function () {
    $ctx = payrollContext();

    $this->putJson('/api/v1/subscriber/team/'.$ctx['sara']->id, ['salary' => 450000])
        ->assertOk()
        ->assertJsonPath('data.member.salary', 450000);
});
