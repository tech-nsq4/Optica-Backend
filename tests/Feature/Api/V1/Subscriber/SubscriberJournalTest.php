<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, subscriber: Subscriber, branch: Branch}
 */
function journalContext(): array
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

it('seeds chart of accounts and creates a balanced journal entry', function () {
    $ctx = journalContext();
    $today = now('Asia/Riyadh')->toDateString();

    $index = $this->getJson('/api/v1/subscriber/journal?from='.$today.'&to='.$today)
        ->assertOk();

    expect($index->json('data.accounts'))->toHaveCount(count(JournalService::DEFAULT_ACCOUNTS))
        ->and(collect($index->json('data.accounts'))->firstWhere('code', '1110')['treasury'])->toBe('cash');

    $expense = LedgerAccount::query()
        ->where('subscriber_id', $ctx['subscriber']->id)
        ->where('code', '5150')
        ->firstOrFail();
    $cash = LedgerAccount::query()
        ->where('subscriber_id', $ctx['subscriber']->id)
        ->where('code', '1110')
        ->firstOrFail();

    $create = $this->postJson('/api/v1/subscriber/journal/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $today,
        'notes' => 'مصروف نثري',
        'lines' => [
            ['account_id' => $expense->id, 'debit' => 15000, 'credit' => 0, 'description' => 'قرطاسية'],
            ['account_id' => $cash->id, 'debit' => 0, 'credit' => 15000],
        ],
    ])->assertCreated();

    $create
        ->assertJsonPath('data.entry.number', 'JE-0001')
        ->assertJsonPath('data.entry.total', 15000)
        ->assertJsonPath('data.entry.voided', false)
        ->assertJsonPath('data.entry.lines.0.code', '5150');

    $this->getJson('/api/v1/subscriber/reports/profits?preset=month')
        ->assertOk()
        ->assertJsonPath('data.journal_expenses', 15000)
        ->assertJsonPath('data.journal_income', 0);

    $ledger = $this->getJson('/api/v1/subscriber/journal/ledger?account_id='.$expense->id.'&from='.$today.'&to='.$today)
        ->assertOk();

    $ledger
        ->assertJsonPath('data.opening', 0)
        ->assertJsonPath('data.closing', 15000)
        ->assertJsonPath('data.lines.0.debit', 15000);

    $id = $create->json('data.entry.id');
    $this->postJson('/api/v1/subscriber/journal/entries/'.$id.'/void', [
        'reason' => 'قيد خاطئ',
    ])->assertOk()->assertJsonPath('data.entry.voided', true);

    $this->getJson('/api/v1/subscriber/reports/profits?preset=month')
        ->assertOk()
        ->assertJsonPath('data.journal_expenses', 0);
});

it('rejects unbalanced journal entries and creates custom accounts', function () {
    $ctx = journalContext();
    $today = now('Asia/Riyadh')->toDateString();

    $this->getJson('/api/v1/subscriber/journal/accounts')->assertOk();

    $cash = LedgerAccount::query()
        ->where('subscriber_id', $ctx['subscriber']->id)
        ->where('code', '1110')
        ->firstOrFail();
    $expense = LedgerAccount::query()
        ->where('subscriber_id', $ctx['subscriber']->id)
        ->where('code', '5150')
        ->firstOrFail();

    $this->postJson('/api/v1/subscriber/journal/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $today,
        'lines' => [
            ['account_id' => $expense->id, 'debit' => 1000],
            ['account_id' => $cash->id, 'credit' => 500],
        ],
    ])->assertStatus(422);

    $this->postJson('/api/v1/subscriber/journal/accounts', [
        'code' => '5190',
        'name' => 'مصروف ضيافة',
        'type' => 'expense',
        'parent_code' => '5',
        'active' => '1',
    ])->assertCreated()->assertJsonPath('data.account.code', '5190');
});
