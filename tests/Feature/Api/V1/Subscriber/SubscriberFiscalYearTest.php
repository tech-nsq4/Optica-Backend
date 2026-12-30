<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Expense;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Last year: 1,000 SAR other revenue in B1 and 300 SAR rent in B2 (net profit 700 SAR).
 *
 * @return array{subscriber: Subscriber, branch: Branch, otherBranch: Branch, owner: User, year: int}
 */
function fiscalYearContext(): array
{
    $subscriber = Subscriber::factory()->active()->withAutoJournal()->create();
    app(RoleService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $otherBranch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2']);

    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    Sanctum::actingAs($owner, ['subscriber']);
    test()->getJson('/api/v1/subscriber/journal/accounts')->assertOk();

    $year = (int) now('Asia/Riyadh')->subYear()->year;

    fiscalYearManualEntry($subscriber, $branch, $year.'-03-10', '1110', '4900', 100000)->assertCreated();
    fiscalYearManualEntry($subscriber, $otherBranch, $year.'-06-15', '5120', '1110', 30000)->assertCreated();

    return compact('subscriber', 'branch', 'otherBranch', 'owner', 'year');
}

function fiscalYearManualEntry(Subscriber $subscriber, Branch $branch, string $date, string $debitCode, string $creditCode, int $amount): TestResponse
{
    $accountId = fn (string $code): int => (int) LedgerAccount::query()
        ->where('subscriber_id', $subscriber->id)
        ->where('code', $code)
        ->value('id');

    return test()->postJson('/api/v1/subscriber/journal/entries', [
        'branch_id' => $branch->id,
        'entry_date' => $date,
        'lines' => [
            ['account_id' => $accountId($debitCode), 'debit' => $amount],
            ['account_id' => $accountId($creditCode), 'credit' => $amount],
        ],
    ]);
}

/**
 * @return array<string, int>
 */
function yearClosingNetByCode(int $closingId): array
{
    $totals = [];

    JournalLine::query()
        ->with('account')
        ->whereHas('entry', fn ($query) => $query
            ->where('source_type', 'year_closing')
            ->where('source_id', $closingId)
            ->whereNull('voided_at'))
        ->get()
        ->each(function (JournalLine $line) use (&$totals): void {
            $code = $line->account->code;
            $totals[$code] = ($totals[$code] ?? 0) + (int) $line->debit - (int) $line->credit;
        });

    return $totals;
}

it('closes a fiscal year into retained earnings per branch and locks the year', function () {
    $ctx = fiscalYearContext();
    $year = $ctx['year'];

    $this->getJson('/api/v1/subscriber/journal/fiscal-years')
        ->assertOk()
        ->assertJsonPath('data.closed_through', null)
        ->assertJsonPath('data.next_year', $year);

    $this->getJson('/api/v1/subscriber/journal/fiscal-years/preview?year='.$year)
        ->assertOk()
        ->assertJsonCount(2, 'data.branches')
        ->assertJsonPath('data.revenue', 100000)
        ->assertJsonPath('data.expenses', 30000)
        ->assertJsonPath('data.net_profit', 70000)
        ->assertJsonPath('data.retained_earnings_account.code', '3300');

    $closingId = $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year])
        ->assertCreated()
        ->assertJsonPath('data.closing.year', $year)
        ->assertJsonPath('data.closing.status', 'closed')
        ->assertJsonPath('data.closing.net_profit', 70000)
        ->assertJsonPath('data.closing.closed_by.id', $ctx['owner']->id)
        ->assertJsonCount(2, 'data.closing.entries')
        ->json('data.closing.id');

    expect(yearClosingNetByCode($closingId))->toEqual(['4900' => 100000, '3300' => -70000, '5120' => -30000])
        ->and(JournalEntry::query()->where('source_type', 'year_closing')->pluck('entry_date')->map->toDateString()->unique()->all())
        ->toBe([$year.'-12-31']);

    $this->getJson('/api/v1/subscriber/journal/statements/income-statement?from='.$year.'-01-01&to='.$year.'-12-31')
        ->assertOk()
        ->assertJsonPath('data.net_profit', 70000);

    $balanceSheet = $this->getJson('/api/v1/subscriber/journal/statements/balance-sheet?as_of='.$year.'-12-31')
        ->assertOk()
        ->assertJsonPath('data.equity.unclosed_earnings', 0)
        ->assertJsonPath('data.equity.total', 70000)
        ->assertJsonPath('data.balanced', true);
    expect(collect($balanceSheet->json('data.equity.lines'))->pluck('amount', 'code')->all())->toBe(['3300' => 70000]);

    $this->getJson('/api/v1/subscriber/journal/fiscal-years')
        ->assertOk()
        ->assertJsonPath('data.closed_through', $year.'-12-31')
        ->assertJsonPath('data.next_year', null)
        ->assertJsonCount(1, 'data.closings');

    fiscalYearManualEntry($ctx['subscriber'], $ctx['branch'], $year.'-07-01', '5120', '1110', 1000)
        ->assertStatus(422)
        ->assertJsonPath('errors.date.0', 'Fiscal year '.$year.' is closed.');

    $this->postJson('/api/v1/subscriber/treasury/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $year.'-07-01',
        'kind' => 'in',
        'account' => 'cash',
        'amount' => 1000,
    ])->assertStatus(422)->assertJsonValidationErrors('date');

    $this->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $ctx['branch']->id,
        'expense_date' => $year.'-07-01',
        'category' => 'rent',
        'amount' => 1000,
        'method' => 'cash',
    ])->assertStatus(422)->assertJsonValidationErrors('expense_date');
    expect(Expense::query()->count())->toBe(0);

    $closingEntry = JournalEntry::query()->where('source_type', 'year_closing')->firstOrFail();
    $this->postJson('/api/v1/subscriber/journal/entries/'.$closingEntry->id.'/void', ['reason' => 'test'])
        ->assertStatus(422);
    expect($closingEntry->refresh()->isVoided())->toBeFalse();

    fiscalYearManualEntry($ctx['subscriber'], $ctx['branch'], now('Asia/Riyadh')->toDateString(), '5120', '1110', 1000)
        ->assertCreated();
});

it('closes years in order, only after they end and only by all-branch users', function () {
    $ctx = fiscalYearContext();
    $year = $ctx['year'];

    $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year + 1])
        ->assertStatus(422)
        ->assertJsonPath('errors.year.0', 'Fiscal year '.($year + 1).' has not ended yet.');

    fiscalYearManualEntry($ctx['subscriber'], $ctx['branch'], ($year - 1).'-11-01', '1110', '4900', 5000)->assertCreated();

    $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year])
        ->assertStatus(422)
        ->assertJsonPath('errors.year.0', 'Close fiscal year '.($year - 1).' first.');

    $this->getJson('/api/v1/subscriber/journal/fiscal-years')->assertJsonPath('data.next_year', $year - 1);

    $accountant = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'branch_accountant',
        'name' => 'محاسب فرع',
        'is_system' => false,
        'permissions' => ['settings.manage', 'journal.view'],
    ]);
    $branchUser = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['branch']->id,
        'role_id' => $accountant->id,
    ]);
    Sanctum::actingAs($branchUser, ['subscriber']);

    $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year - 1])->assertForbidden();

    Sanctum::actingAs($ctx['owner'], ['subscriber']);

    $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year - 1])
        ->assertCreated()
        ->assertJsonPath('data.closing.net_profit', 5000);
    $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year - 1])
        ->assertStatus(422)
        ->assertJsonPath('errors.year.0', 'Fiscal year '.($year - 1).' is already closed.');
    $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year])
        ->assertCreated()
        ->assertJsonPath('data.closing.net_profit', 70000);
});

it('lets only the owner reopen the latest closed year', function () {
    $ctx = fiscalYearContext();
    $year = $ctx['year'];

    fiscalYearManualEntry($ctx['subscriber'], $ctx['branch'], ($year - 1).'-11-01', '1110', '4900', 5000)->assertCreated();
    $earlierId = $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year - 1])->assertCreated()->json('data.closing.id');
    $latestId = $this->postJson('/api/v1/subscriber/journal/fiscal-years', ['year' => $year])->assertCreated()->json('data.closing.id');

    $accountant = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'chief_accountant',
        'name' => 'محاسب أول',
        'is_system' => false,
        'permissions' => ['settings.manage', 'journal.view'],
    ]);
    $ctx['owner']->update(['role_id' => $accountant->id]);

    $this->postJson('/api/v1/subscriber/journal/fiscal-years/'.$latestId.'/reopen')->assertForbidden();

    $ctx['owner']->update(['role_id' => Role::query()->where('subscriber_id', $ctx['subscriber']->id)->where('key', 'owner')->value('id')]);
    $ctx['owner']->unsetRelation('role');

    $this->postJson('/api/v1/subscriber/journal/fiscal-years/'.$earlierId.'/reopen')
        ->assertStatus(422)
        ->assertJsonPath('errors.closing.0', 'Reopen fiscal year '.$year.' first.');

    $this->postJson('/api/v1/subscriber/journal/fiscal-years/'.$latestId.'/reopen', ['reason' => 'تسوية متأخرة'])
        ->assertOk()
        ->assertJsonPath('data.closing.status', 'reopened')
        ->assertJsonPath('data.closing.reopen_reason', 'تسوية متأخرة')
        ->assertJsonPath('data.closing.reopened_by.id', $ctx['owner']->id)
        ->assertJsonPath('data.closing.entries.0.voided', true);

    expect(yearClosingNetByCode($latestId))->toBe([]);

    $this->getJson('/api/v1/subscriber/journal/statements/balance-sheet')
        ->assertOk()
        ->assertJsonPath('data.equity.unclosed_earnings', 70000)
        ->assertJsonPath('data.balanced', true);

    $this->getJson('/api/v1/subscriber/journal/fiscal-years')
        ->assertOk()
        ->assertJsonPath('data.closed_through', ($year - 1).'-12-31')
        ->assertJsonPath('data.next_year', $year);

    fiscalYearManualEntry($ctx['subscriber'], $ctx['branch'], $year.'-07-01', '5120', '1110', 1000)->assertCreated();

    $this->postJson('/api/v1/subscriber/journal/fiscal-years/'.$latestId.'/reopen')
        ->assertStatus(422)
        ->assertJsonPath('errors.closing.0', 'This fiscal year is already reopened.');
});
