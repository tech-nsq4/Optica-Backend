<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\JournalService;
use App\Services\Subscriber\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, owner: User, accounts: array<string, int>}
 */
function bankReconciliationContext(bool $autoJournal = true): array
{
    test()->travelTo(Carbon::parse('2026-06-15 09:00:00', 'Asia/Riyadh'));

    $factory = Subscriber::factory()->active();
    $subscriber = ($autoJournal ? $factory->withAutoJournal() : $factory)->create();
    app(RoleService::class)->ensureDefaults($subscriber);
    app(JournalService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    Sanctum::actingAs($owner, ['subscriber']);

    $accounts = LedgerAccount::query()
        ->where('subscriber_id', $subscriber->id)
        ->whereIn('code', ['1120204', '3100', '4900', '5150', '5130109'])
        ->pluck('id', 'code')
        ->map(fn ($id): int => (int) $id)
        ->all();

    return compact('subscriber', 'branch', 'owner', 'accounts');
}

/**
 * Posts a manual entry moving the amount between the bank and another account and returns the bank journal line id.
 *
 * @param  array{branch: Branch, accounts: array<string, int>}  $ctx
 * @return array{entry_id: int, line_id: int}
 */
function bankMovement(array $ctx, string $date, int $amount, string $otherCode): array
{
    $bank = $ctx['accounts']['1120204'];
    $other = $ctx['accounts'][$otherCode];

    $entryId = (int) test()->postJson('/api/v1/subscriber/journal/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => $date,
        'notes' => 'حركة بنكية',
        'lines' => $amount > 0
            ? [['account_id' => $bank, 'debit' => $amount], ['account_id' => $other, 'credit' => $amount]]
            : [['account_id' => $other, 'debit' => -$amount], ['account_id' => $bank, 'credit' => -$amount]],
    ])->assertCreated()->json('data.entry.id');

    return [
        'entry_id' => $entryId,
        'line_id' => (int) JournalLine::query()->where('journal_entry_id', $entryId)->where('account_id', $bank)->value('id'),
    ];
}

it('matches a statement automatically and manually, closes the month and chains the next one', function () {
    $ctx = bankReconciliationContext();

    $capital = bankMovement($ctx, '2026-05-03', 500000, '3100');
    $rent = bankMovement($ctx, '2026-05-10', -20000, '5150');
    $cheque = bankMovement($ctx, '2026-05-27', -30000, '5150');

    $create = $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-05',
        'statement_opening' => 0,
        'statement_closing' => 478500,
        'lines' => [
            ['date' => '2026-05-04', 'amount' => 500000, 'description' => 'إيداع رأس المال', 'reference' => 'DEP-1'],
            ['date' => '2026-05-11', 'amount' => -20000, 'description' => 'تحويل إيجار'],
            ['date' => '2026-05-15', 'amount' => -1500, 'description' => 'عمولة بنكية'],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.reconciliation.status', 'open')
        ->assertJsonPath('data.reconciliation.account.code', '1120204')
        ->assertJsonPath('data.statement_lines.0.match_type', 'auto')
        ->assertJsonPath('data.statement_lines.0.book_line.id', $capital['line_id'])
        ->assertJsonPath('data.statement_lines.1.book_line.id', $rent['line_id'])
        ->assertJsonPath('data.statement_lines.2.book_line', null)
        ->assertJsonPath('data.outstanding_book_lines.0.id', $cheque['line_id'])
        ->assertJsonPath('data.summary.outstanding_withdrawals', 30000)
        ->assertJsonPath('data.summary.adjusted_bank_balance', 448500)
        ->assertJsonPath('data.summary.book_balance', 450000)
        ->assertJsonPath('data.summary.difference', -1500)
        ->assertJsonPath('data.summary.unmatched_lines', 1);

    $reconciliationId = $create->json('data.reconciliation.id');
    $feeLineId = $create->json('data.statement_lines.2.id');
    $url = '/api/v1/subscriber/journal/bank-reconciliations/'.$reconciliationId;

    $this->postJson($url.'/close')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reconciliation' => 'The reconciliation has a difference of -15.00 SAR.']);

    $this->postJson($url.'/match', ['statement_line_id' => $feeLineId, 'journal_line_id' => $cheque['line_id']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['journal_line_id' => 'The amounts do not match.']);

    $fee = bankMovement($ctx, '2026-05-15', -1500, '5130109');

    $this->postJson($url.'/match', ['statement_line_id' => $feeLineId, 'journal_line_id' => $fee['line_id']])
        ->assertOk()
        ->assertJsonPath('data.statement_lines.2.match_type', 'manual')
        ->assertJsonPath('data.summary.book_balance', 448500)
        ->assertJsonPath('data.summary.difference', 0);

    $this->postJson('/api/v1/subscriber/journal/entries/'.$rent['entry_id'].'/void', ['reason' => 'خطأ'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['entry' => 'This entry is matched in a bank reconciliation; unmatch it first.']);

    $this->postJson($url.'/close')
        ->assertOk()
        ->assertJsonPath('data.reconciliation.status', 'closed')
        ->assertJsonPath('data.reconciliation.book_balance', 448500)
        ->assertJsonPath('data.reconciliation.outstanding_withdrawals', 30000)
        ->assertJsonPath('data.outstanding_book_lines', []);

    $this->postJson($url.'/unmatch', ['statement_line_id' => $feeLineId])
        ->assertUnprocessable();

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-06',
        'statement_opening' => 0,
        'statement_closing' => -30000,
        'lines' => [['date' => '2026-06-02', 'amount' => -30000]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['statement_opening' => 'The opening balance must equal the previous statement closing balance of 4785.00 SAR.']);

    $june = $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-06',
        'statement_opening' => 478500,
        'statement_closing' => 448500,
        'lines' => [['date' => '2026-06-02', 'amount' => -30000, 'description' => 'صرف شيك']],
    ])
        ->assertCreated()
        ->assertJsonPath('data.statement_lines.0.book_line.id', $cheque['line_id'])
        ->assertJsonPath('data.summary.difference', 0);

    $juneUrl = '/api/v1/subscriber/journal/bank-reconciliations/'.$june->json('data.reconciliation.id');

    $this->postJson($juneUrl.'/close')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reconciliation' => 'The statement month has not ended yet.']);

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-04',
        'statement_opening' => 0,
        'statement_closing' => 100,
        'lines' => [['date' => '2026-04-02', 'amount' => 100]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['month' => 'Reconciliations follow the months in order; 2026-05 is already reconciled.']);

    $this->postJson($url.'/reopen')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reconciliation' => 'Delete or reopen the reconciliation of 2026-06 first.']);

    $this->getJson('/api/v1/subscriber/journal/bank-reconciliations')
        ->assertOk()
        ->assertJsonCount(2, 'data.reconciliations')
        ->assertJsonPath('data.reconciliations.0.month', '2026-06')
        ->assertJsonPath('data.reconciliations.1.lines_count', 3)
        ->assertJsonPath('data.reconciliations.1.matched_lines_count', 3);

    $this->deleteJson($juneUrl)->assertOk();

    $this->postJson($url.'/reopen')
        ->assertOk()
        ->assertJsonPath('data.reconciliation.status', 'open')
        ->assertJsonPath('data.reconciliation.book_balance', null)
        ->assertJsonPath('data.outstanding_book_lines.0.id', $cheque['line_id'])
        ->assertJsonPath('data.summary.difference', 0);

    $this->postJson($url.'/unmatch', ['statement_line_id' => $feeLineId])
        ->assertOk()
        ->assertJsonPath('data.summary.difference', -1500);
});

it('imports a bank CSV with deposit and withdrawal columns and clears a book entry the bank split into two lines', function () {
    $ctx = bankReconciliationContext();

    $deposit = bankMovement($ctx, '2026-05-05', 100000, '4900');
    $transfer = bankMovement($ctx, '2026-05-20', -7000, '5150');

    $csv = "\u{FEFF}التاريخ,البيان,المرجع,إيداع,سحب\n"
        ."05/05/2026,Cash deposit,DEP-9,\"1,000.00\",\n"
        ."\n"
        ."21/5/2026,Transfer part 1,TR-1,,40.00\n"
        ."21/05/2026,Transfer part 2,TR-2,,30.00\n"
        ."2026-05-31,Monthly fee,,,(25.50)\n";

    $create = $this->post('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-05',
        'statement_opening' => 0,
        'statement_closing' => 90450,
        'file' => UploadedFile::fake()->createWithContent('alrajhi-may.csv', $csv),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.reconciliation.original_filename', 'alrajhi-may.csv')
        ->assertJsonCount(4, 'data.statement_lines')
        ->assertJsonPath('data.statement_lines.0.amount', 100000)
        ->assertJsonPath('data.statement_lines.0.reference', 'DEP-9')
        ->assertJsonPath('data.statement_lines.0.book_line.id', $deposit['line_id'])
        ->assertJsonPath('data.statement_lines.1.amount', -4000)
        ->assertJsonPath('data.statement_lines.3.amount', -2550)
        ->assertJsonPath('data.summary.outstanding_withdrawals', 7000)
        ->assertJsonPath('data.summary.difference', -9550);

    $url = '/api/v1/subscriber/journal/bank-reconciliations/'.$create->json('data.reconciliation.id');

    $this->postJson($url.'/clear', ['journal_line_id' => $transfer['line_id'], 'reason' => 'البنك نفّذ التحويل على دفعتين'])
        ->assertOk()
        ->assertJsonPath('data.outstanding_book_lines', [])
        ->assertJsonPath('data.cleared_book_lines.0.id', $transfer['line_id'])
        ->assertJsonPath('data.cleared_book_lines.0.reason', 'البنك نفّذ التحويل على دفعتين')
        ->assertJsonPath('data.summary.difference', -2550);

    $this->postJson('/api/v1/subscriber/journal/entries/'.$transfer['entry_id'].'/void', ['reason' => 'خطأ'])
        ->assertUnprocessable();

    $this->postJson($url.'/unclear', ['journal_line_id' => $transfer['line_id']])
        ->assertOk()
        ->assertJsonPath('data.cleared_book_lines', [])
        ->assertJsonPath('data.outstanding_book_lines.0.id', $transfer['line_id']);

    $this->postJson('/api/v1/subscriber/journal/entries/'.$transfer['entry_id'].'/void', ['reason' => 'خطأ'])
        ->assertOk();

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.outstanding_book_lines', [])
        ->assertJsonPath('data.summary.book_balance', 100000);

    $this->post('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-04',
        'statement_opening' => 0,
        'statement_closing' => 0,
        'file' => UploadedFile::fake()->createWithContent('bad.csv', "date,amount\n31/02/2026,10\n2026-04-03,abc\n2026-05-01,5\n"),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => 'Row 2: invalid date.'])
        ->assertJsonPath('errors.file.1', 'Row 3: invalid amount.')
        ->assertJsonPath('errors.file.2', 'Row 4: the date is outside the statement month.');
});

it('guards statement input, auto journal and branch access', function () {
    $ctx = bankReconciliationContext(autoJournal: false);

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-05',
        'statement_opening' => 0,
        'statement_closing' => 100,
        'lines' => [['date' => '2026-05-02', 'amount' => 100]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['month' => 'Start automatic journal entries before reconciling the bank.']);

    $ctx['subscriber']->forceFill(['auto_journal_started_at' => now()])->save();
    Sanctum::actingAs($ctx['owner']->fresh(), ['subscriber']);

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-05',
        'statement_opening' => 0,
        'statement_closing' => 999,
        'lines' => [['date' => '2026-05-02', 'amount' => 100]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['statement_closing' => 'The statement does not add up: opening 0.00 + lines 1.00 is not the closing 9.99 SAR.']);

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-05',
        'statement_opening' => 0,
        'statement_closing' => 100,
        'lines' => [['date' => '2026-06-02', 'amount' => 100]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.date' => 'The date is outside the statement month.']);

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-07',
        'statement_opening' => 0,
        'statement_closing' => 100,
        'lines' => [['date' => '2026-07-02', 'amount' => 100]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['month' => 'The statement month cannot be in the future.']);

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-05',
        'statement_opening' => 0,
        'statement_closing' => 100,
        'account_id' => $ctx['accounts']['5150'],
        'lines' => [['date' => '2026-05-02', 'amount' => 100]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['account_id' => 'The selected bank account is invalid.']);

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', ['month' => '2026-05', 'statement_opening' => 0, 'statement_closing' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file', 'lines']);

    $mayId = $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-05',
        'statement_opening' => 0,
        'statement_closing' => 100,
        'lines' => [['date' => '2026-05-02', 'amount' => 100]],
    ])->assertCreated()->json('data.reconciliation.id');

    $this->postJson('/api/v1/subscriber/journal/bank-reconciliations', [
        'month' => '2026-06',
        'statement_opening' => 100,
        'statement_closing' => 200,
        'lines' => [['date' => '2026-06-02', 'amount' => 100]],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['month' => 'Close the reconciliation of 2026-05 first.']);

    $accountant = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'branch_accountant',
        'name' => 'محاسب فرع',
        'is_system' => false,
        'permissions' => ['journal.view', 'journal.manage'],
    ]);
    $restricted = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['branch']->id,
        'role_id' => $accountant->id,
    ]);
    $restricted->branches()->attach($ctx['branch']->id);
    Sanctum::actingAs($restricted, ['subscriber']);

    $this->getJson('/api/v1/subscriber/journal/bank-reconciliations')->assertForbidden();
    $this->getJson('/api/v1/subscriber/journal/bank-reconciliations/'.$mayId)->assertForbidden();

    $other = Subscriber::factory()->active()->withAutoJournal()->create();
    app(RoleService::class)->ensureDefaults($other);
    $stranger = User::factory()->forSubscriber($other)->create([
        'all_branches' => true,
        'role_id' => Role::query()->where('subscriber_id', $other->id)->where('key', 'owner')->value('id'),
    ]);
    Sanctum::actingAs($stranger, ['subscriber']);

    $this->getJson('/api/v1/subscriber/journal/bank-reconciliations/'.$mayId)->assertNotFound();
});
