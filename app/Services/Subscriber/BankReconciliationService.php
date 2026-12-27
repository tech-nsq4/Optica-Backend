<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\BankClearedLine;
use App\Models\Subscriber\BankReconciliation;
use App\Models\Subscriber\BankStatementLine;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Monthly bank reconciliation: statement lines matched to bank journal lines, then the month is closed at zero difference.
 */
class BankReconciliationService
{
    private const TIMEZONE = 'Asia/Riyadh';

    private const MAX_LINES = 2000;

    private const MATCH_DAYS_BEFORE = 7;

    private const MATCH_DAYS_AFTER = 3;

    private const RELATIONS = ['account', 'creator', 'closer'];

    /**
     * @var array<string, list<string>>
     */
    private const CSV_COLUMNS = [
        'date' => ['date', 'transaction date', 'value date', 'posting date', 'التاريخ', 'تاريخ', 'تاريخ العملية'],
        'description' => ['description', 'details', 'narrative', 'البيان', 'الوصف', 'التفاصيل'],
        'reference' => ['reference', 'ref', 'المرجع', 'رقم المرجع'],
        'amount' => ['amount', 'المبلغ'],
        'deposit' => ['deposit', 'credit', 'إيداع', 'ايداع', 'دائن'],
        'withdrawal' => ['withdrawal', 'debit', 'سحب', 'مدين'],
    ];

    public function __construct(private AutoJournalService $autoJournalService) {}

    /**
     * @return Collection<int, BankReconciliation>
     */
    public function index(User $user): Collection
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);

        return BankReconciliation::query()
            ->with(self::RELATIONS)
            ->withCount([
                'lines',
                'lines as matched_lines_count' => fn ($query) => $query->whereNotNull('journal_line_id'),
            ])
            ->where('subscriber_id', $subscriber->id)
            ->orderByDesc('month')
            ->orderBy('account_id')
            ->get();
    }

    /**
     * @param  array{month: string, statement_opening: int, statement_closing: int, account_id?: int|null, lines?: list<array{date: string, amount: int, description?: string|null, reference?: string|null}>}  $data
     */
    public function create(User $user, array $data, ?UploadedFile $file): BankReconciliation
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);

        if ($subscriber->auto_journal_started_at === null) {
            throw ValidationException::withMessages([
                'month' => ['Start automatic journal entries before reconciling the bank.'],
            ]);
        }

        $this->autoJournalService->ensureSystemAccounts($subscriber->id);
        $account = $this->resolveAccount($subscriber, $data['account_id'] ?? null);
        $month = (string) $data['month'];
        [$from, $to] = $this->monthBounds($month);

        if ($month > Carbon::now(self::TIMEZONE)->format('Y-m')) {
            throw ValidationException::withMessages([
                'month' => ['The statement month cannot be in the future.'],
            ]);
        }

        $lines = $file !== null
            ? $this->parseCsv($file, $from, $to)
            : $this->normalizeLines($data['lines'] ?? [], $from, $to);

        if ($lines === []) {
            throw ValidationException::withMessages([
                'lines' => ['The statement has no lines.'],
            ]);
        }

        $opening = (int) $data['statement_opening'];
        $closing = (int) $data['statement_closing'];
        $movement = (int) array_sum(array_column($lines, 'amount'));

        if ($opening + $movement !== $closing) {
            throw ValidationException::withMessages([
                'statement_closing' => ['The statement does not add up: opening '.$this->sar($opening).' + lines '.$this->sar($movement).' is not the closing '.$this->sar($closing).' SAR.'],
            ]);
        }

        $reconciliation = DB::transaction(function () use ($user, $subscriber, $account, $month, $from, $to, $opening, $closing, $lines, $file): BankReconciliation {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();
            $this->assertCanCreate($subscriber->id, (int) $account->id, $month, $opening);

            $reconciliation = BankReconciliation::query()->create([
                'subscriber_id' => $subscriber->id,
                'account_id' => $account->id,
                'month' => $month,
                'period_from' => $from->toDateString(),
                'period_to' => $to->toDateString(),
                'statement_opening' => $opening,
                'statement_closing' => $closing,
                'original_filename' => $file?->getClientOriginalName(),
                'status' => BankReconciliation::STATUS_OPEN,
                'created_by' => $user->id,
            ]);

            foreach ($lines as $index => $line) {
                BankStatementLine::query()->create([
                    'bank_reconciliation_id' => $reconciliation->id,
                    'line_date' => $line['date'],
                    'description' => $line['description'],
                    'reference' => $line['reference'],
                    'amount' => $line['amount'],
                    'sort' => $index,
                ]);
            }

            $this->runAutoMatch($user, $reconciliation);

            return $reconciliation;
        });

        return $reconciliation->load(self::RELATIONS);
    }

    /**
     * @return array<string, mixed>
     */
    public function show(User $user, BankReconciliation $reconciliation): array
    {
        $this->assertOwns($user, $reconciliation);
        $this->assertAllBranches($user);

        $reconciliation->loadMissing(self::RELATIONS);
        $statementLines = $reconciliation->lines()->get();
        $bookLines = $this->bookLinesById(array_values(array_filter($statementLines->pluck('journal_line_id')->all())));
        $cleared = $reconciliation->clearedLines()->get();
        $clearedBook = $this->bookLinesById($cleared->pluck('journal_line_id')->all());
        $outstanding = $reconciliation->isClosed() ? [] : $this->outstanding($reconciliation);

        return [
            'summary' => $this->summary($reconciliation, $statementLines, $outstanding),
            'statement_lines' => $statementLines->map(fn (BankStatementLine $line): array => [
                'id' => (int) $line->id,
                'line_date' => $line->line_date->toDateString(),
                'description' => $line->description,
                'reference' => $line->reference,
                'amount' => (int) $line->amount,
                'match_type' => $line->match_type,
                'book_line' => $line->journal_line_id !== null ? ($bookLines[(int) $line->journal_line_id] ?? null) : null,
            ])->values()->all(),
            'outstanding_book_lines' => $outstanding,
            'cleared_book_lines' => $cleared->map(fn (BankClearedLine $line): array => [
                ...($clearedBook[(int) $line->journal_line_id] ?? ['id' => (int) $line->journal_line_id]),
                'reason' => $line->reason,
            ])->values()->all(),
        ];
    }

    public function autoMatch(User $user, BankReconciliation $reconciliation): int
    {
        $this->assertEditable($user, $reconciliation);

        return DB::transaction(fn (): int => $this->runAutoMatch($user, $reconciliation));
    }

    public function match(User $user, BankReconciliation $reconciliation, int $statementLineId, int $journalLineId): void
    {
        $this->assertEditable($user, $reconciliation);

        DB::transaction(function () use ($user, $reconciliation, $statementLineId, $journalLineId): void {
            $line = $this->statementLine($reconciliation, $statementLineId);

            if ($line->journal_line_id !== null) {
                throw ValidationException::withMessages([
                    'statement_line_id' => ['The statement line is already matched.'],
                ]);
            }

            $book = $this->outstandingQuery($reconciliation)->where('jl.id', $journalLineId)->first(['jl.debit', 'jl.credit']);
            if ($book === null) {
                throw ValidationException::withMessages([
                    'journal_line_id' => ['The selected book entry is not available for matching.'],
                ]);
            }

            if ((int) $book->debit - (int) $book->credit !== (int) $line->amount) {
                throw ValidationException::withMessages([
                    'journal_line_id' => ['The amounts do not match.'],
                ]);
            }

            $line->forceFill([
                'journal_line_id' => $journalLineId,
                'match_type' => BankStatementLine::MATCH_MANUAL,
                'matched_by' => $user->id,
                'matched_at' => now(),
            ])->save();
        });
    }

    public function unmatch(User $user, BankReconciliation $reconciliation, int $statementLineId): void
    {
        $this->assertEditable($user, $reconciliation);
        $line = $this->statementLine($reconciliation, $statementLineId);

        $line->forceFill([
            'journal_line_id' => null,
            'match_type' => null,
            'matched_by' => null,
            'matched_at' => null,
        ])->save();
    }

    /**
     * Marks a book line as already reflected in the bank (no statement line of its own), e.g. two entries cancelling each other.
     */
    public function clear(User $user, BankReconciliation $reconciliation, int $journalLineId, ?string $reason): void
    {
        $this->assertEditable($user, $reconciliation);

        DB::transaction(function () use ($user, $reconciliation, $journalLineId, $reason): void {
            if (! $this->outstandingQuery($reconciliation)->where('jl.id', $journalLineId)->exists()) {
                throw ValidationException::withMessages([
                    'journal_line_id' => ['The selected book entry is not available for matching.'],
                ]);
            }

            BankClearedLine::query()->create([
                'bank_reconciliation_id' => $reconciliation->id,
                'journal_line_id' => $journalLineId,
                'reason' => filled($reason) ? trim((string) $reason) : null,
                'created_by' => $user->id,
            ]);
        });
    }

    public function unclear(User $user, BankReconciliation $reconciliation, int $journalLineId): void
    {
        $this->assertEditable($user, $reconciliation);

        $deleted = $reconciliation->clearedLines()->where('journal_line_id', $journalLineId)->delete();
        if ($deleted === 0) {
            throw ValidationException::withMessages([
                'journal_line_id' => ['The selected book entry is not cleared in this reconciliation.'],
            ]);
        }
    }

    public function close(User $user, BankReconciliation $reconciliation): BankReconciliation
    {
        $this->assertEditable($user, $reconciliation);

        if ($reconciliation->period_to->toDateString() >= Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                'reconciliation' => ['The statement month has not ended yet.'],
            ]);
        }

        DB::transaction(function () use ($user, $reconciliation): void {
            Subscriber::query()->whereKey($reconciliation->subscriber_id)->lockForUpdate()->first();

            $earlierOpen = BankReconciliation::query()
                ->where('subscriber_id', $reconciliation->subscriber_id)
                ->where('account_id', $reconciliation->account_id)
                ->where('status', BankReconciliation::STATUS_OPEN)
                ->where('month', '<', $reconciliation->month)
                ->min('month');

            if ($earlierOpen !== null) {
                throw ValidationException::withMessages([
                    'reconciliation' => ['Close the reconciliation of '.$earlierOpen.' first.'],
                ]);
            }

            $summary = $this->summary($reconciliation, $reconciliation->lines()->get(), $this->outstanding($reconciliation));
            if ($summary['difference'] !== 0) {
                throw ValidationException::withMessages([
                    'reconciliation' => ['The reconciliation has a difference of '.$this->sar($summary['difference']).' SAR.'],
                ]);
            }

            $reconciliation->forceFill([
                'status' => BankReconciliation::STATUS_CLOSED,
                'book_balance' => $summary['book_balance'],
                'outstanding_deposits' => $summary['outstanding_deposits'],
                'outstanding_withdrawals' => $summary['outstanding_withdrawals'],
                'closed_at' => now(),
                'closed_by' => $user->id,
            ])->save();
        });

        return $reconciliation->refresh()->load(self::RELATIONS);
    }

    public function reopen(User $user, BankReconciliation $reconciliation): BankReconciliation
    {
        $this->assertOwns($user, $reconciliation);
        $this->assertAllBranches($user);

        if (! $reconciliation->isClosed()) {
            throw ValidationException::withMessages([
                'reconciliation' => ['This reconciliation is not closed.'],
            ]);
        }

        $later = $this->laterMonth($reconciliation);
        if ($later !== null) {
            throw ValidationException::withMessages([
                'reconciliation' => ['Delete or reopen the reconciliation of '.$later.' first.'],
            ]);
        }

        $reconciliation->forceFill([
            'status' => BankReconciliation::STATUS_OPEN,
            'book_balance' => null,
            'outstanding_deposits' => null,
            'outstanding_withdrawals' => null,
            'closed_at' => null,
            'closed_by' => null,
        ])->save();

        return $reconciliation->refresh()->load(self::RELATIONS);
    }

    public function delete(User $user, BankReconciliation $reconciliation): void
    {
        $this->assertEditable($user, $reconciliation);

        $later = $this->laterMonth($reconciliation);
        if ($later !== null) {
            throw ValidationException::withMessages([
                'reconciliation' => ['Delete the reconciliation of '.$later.' first.'],
            ]);
        }

        $reconciliation->delete();
    }

    /**
     * Whether any of the journal lines is matched or cleared in a bank reconciliation.
     *
     * @param  list<int>  $journalLineIds
     */
    public function isAnyLineReconciled(array $journalLineIds): bool
    {
        if ($journalLineIds === []) {
            return false;
        }

        return BankStatementLine::query()->whereIn('journal_line_id', $journalLineIds)->exists()
            || BankClearedLine::query()->whereIn('journal_line_id', $journalLineIds)->exists();
    }

    /**
     * Greedy matching of unmatched statement lines to outstanding book lines with the same amount and the closest date.
     */
    private function runAutoMatch(User $user, BankReconciliation $reconciliation): int
    {
        $candidates = [];
        foreach ($this->outstanding($reconciliation) as $book) {
            $candidates[$book['amount']][] = $book;
        }

        $matched = 0;
        $used = [];

        $reconciliation->lines()->whereNull('journal_line_id')->get()->each(function (BankStatementLine $line) use ($user, &$candidates, &$used, &$matched): void {
            $best = null;
            $bestDistance = null;
            $lineDate = $line->line_date->copy()->startOfDay();

            foreach ($candidates[(int) $line->amount] ?? [] as $book) {
                if (isset($used[$book['id']])) {
                    continue;
                }

                $offset = (int) $lineDate->diffInDays(Carbon::parse($book['entry_date'])->startOfDay(), false);
                if ($offset < -self::MATCH_DAYS_BEFORE || $offset > self::MATCH_DAYS_AFTER) {
                    continue;
                }

                if ($bestDistance === null || abs($offset) < $bestDistance) {
                    $best = $book;
                    $bestDistance = abs($offset);
                }
            }

            if ($best === null) {
                return;
            }

            $used[$best['id']] = true;
            $matched++;

            $line->forceFill([
                'journal_line_id' => $best['id'],
                'match_type' => BankStatementLine::MATCH_AUTO,
                'matched_by' => $user->id,
                'matched_at' => now(),
            ])->save();
        });

        return $matched;
    }

    /**
     * @param  Collection<int, BankStatementLine>  $statementLines
     * @param  list<array{amount: int}>  $outstanding
     * @return array{statement_opening: int, statement_closing: int, outstanding_deposits: int, outstanding_withdrawals: int, adjusted_bank_balance: int, book_balance: int, difference: int, statement_lines: int, matched_lines: int, unmatched_lines: int, unmatched_statement_total: int}
     */
    private function summary(BankReconciliation $reconciliation, Collection $statementLines, array $outstanding): array
    {
        if ($reconciliation->isClosed()) {
            $deposits = (int) $reconciliation->outstanding_deposits;
            $withdrawals = (int) $reconciliation->outstanding_withdrawals;
            $bookBalance = (int) $reconciliation->book_balance;
        } else {
            $amounts = array_column($outstanding, 'amount');
            $deposits = (int) array_sum(array_filter($amounts, fn (int $amount): bool => $amount > 0));
            $withdrawals = (int) -array_sum(array_filter($amounts, fn (int $amount): bool => $amount < 0));
            $bookBalance = $this->bookBalance($reconciliation);
        }

        $unmatched = $statementLines->whereNull('journal_line_id');
        $adjusted = (int) $reconciliation->statement_closing + $deposits - $withdrawals;

        return [
            'statement_opening' => (int) $reconciliation->statement_opening,
            'statement_closing' => (int) $reconciliation->statement_closing,
            'outstanding_deposits' => $deposits,
            'outstanding_withdrawals' => $withdrawals,
            'adjusted_bank_balance' => $adjusted,
            'book_balance' => $bookBalance,
            'difference' => $adjusted - $bookBalance,
            'statement_lines' => $statementLines->count(),
            'matched_lines' => $statementLines->count() - $unmatched->count(),
            'unmatched_lines' => $unmatched->count(),
            'unmatched_statement_total' => (int) $unmatched->sum('amount'),
        ];
    }

    private function bookBalance(BankReconciliation $reconciliation): int
    {
        $row = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.subscriber_id', $reconciliation->subscriber_id)
            ->where('jl.account_id', $reconciliation->account_id)
            ->whereNull('je.voided_at')
            ->whereDate('je.entry_date', '<=', $reconciliation->period_to->toDateString())
            ->selectRaw('COALESCE(SUM(jl.debit), 0) as debit, COALESCE(SUM(jl.credit), 0) as credit')
            ->first();

        return (int) $row->debit - (int) $row->credit;
    }

    /**
     * @return list<array{id: int, entry_id: int, entry_number: string, entry_date: string, description: string|null, source_type: string|null, branch_id: int|null, amount: int}>
     */
    private function outstanding(BankReconciliation $reconciliation): array
    {
        return $this->bookRows($this->outstandingQuery($reconciliation));
    }

    /**
     * Bank book lines from the first reconciliation month through this month that are neither matched nor cleared.
     * The auto-journal opening balance is part of the statement balance, not a bank transaction, so it is left out.
     */
    private function outstandingQuery(BankReconciliation $reconciliation): Builder
    {
        $baseline = BankReconciliation::query()
            ->where('subscriber_id', $reconciliation->subscriber_id)
            ->where('account_id', $reconciliation->account_id)
            ->min('period_from');

        return DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.subscriber_id', $reconciliation->subscriber_id)
            ->where('jl.account_id', $reconciliation->account_id)
            ->whereNull('je.voided_at')
            ->where(fn ($query) => $query->whereNull('je.source_type')->orWhere('je.source_type', '!=', AutoJournalService::SOURCE_OPENING))
            ->whereDate('je.entry_date', '>=', Carbon::parse($baseline ?? $reconciliation->period_from)->toDateString())
            ->whereDate('je.entry_date', '<=', $reconciliation->period_to->toDateString())
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('bank_statement_lines as bsl')->whereColumn('bsl.journal_line_id', 'jl.id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('bank_cleared_lines as bcl')->whereColumn('bcl.journal_line_id', 'jl.id'));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function bookLinesById(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->bookRows(DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->whereIn('jl.id', $ids));

        return collect($rows)->keyBy('id')->all();
    }

    /**
     * @return list<array{id: int, entry_id: int, entry_number: string, entry_date: string, description: string|null, source_type: string|null, branch_id: int|null, amount: int}>
     */
    private function bookRows(Builder $query): array
    {
        return $query
            ->orderBy('je.entry_date')
            ->orderBy('jl.id')
            ->get(['jl.id', 'jl.debit', 'jl.credit', 'jl.description', 'jl.branch_id', 'je.id as entry_id', 'je.number', 'je.entry_date', 'je.notes', 'je.source_type'])
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'entry_id' => (int) $row->entry_id,
                'entry_number' => (string) $row->number,
                'entry_date' => Carbon::parse($row->entry_date)->toDateString(),
                'description' => $row->description ?? $row->notes,
                'source_type' => $row->source_type,
                'branch_id' => $row->branch_id !== null ? (int) $row->branch_id : null,
                'amount' => (int) $row->debit - (int) $row->credit,
            ])
            ->values()
            ->all();
    }

    private function assertCanCreate(int $subscriberId, int $accountId, string $month, int $opening): void
    {
        $existing = BankReconciliation::query()
            ->where('subscriber_id', $subscriberId)
            ->where('account_id', $accountId);

        if ((clone $existing)->where('month', $month)->exists()) {
            throw ValidationException::withMessages([
                'month' => ['A reconciliation for '.$month.' already exists for this account.'],
            ]);
        }

        $later = (clone $existing)->where('month', '>', $month)->min('month');
        if ($later !== null) {
            throw ValidationException::withMessages([
                'month' => ['Reconciliations follow the months in order; '.$later.' is already reconciled.'],
            ]);
        }

        $earlierOpen = (clone $existing)->where('status', BankReconciliation::STATUS_OPEN)->min('month');
        if ($earlierOpen !== null) {
            throw ValidationException::withMessages([
                'month' => ['Close the reconciliation of '.$earlierOpen.' first.'],
            ]);
        }

        $previous = (clone $existing)->orderByDesc('month')->first();
        if ($previous !== null && (int) $previous->statement_closing !== $opening) {
            throw ValidationException::withMessages([
                'statement_opening' => ['The opening balance must equal the previous statement closing balance of '.$this->sar((int) $previous->statement_closing).' SAR.'],
            ]);
        }
    }

    private function laterMonth(BankReconciliation $reconciliation): ?string
    {
        return BankReconciliation::query()
            ->where('subscriber_id', $reconciliation->subscriber_id)
            ->where('account_id', $reconciliation->account_id)
            ->where('month', '>', $reconciliation->month)
            ->min('month');
    }

    private function resolveAccount(Subscriber $subscriber, mixed $accountId): LedgerAccount
    {
        $query = LedgerAccount::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('treasury', TreasuryAccount::Bank->value)
            ->where('is_group', false);

        $account = filled($accountId)
            ? $query->whereKey((int) $accountId)->first()
            : $query->orderByDesc('is_system')->orderBy('id')->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'account_id' => ['The selected bank account is invalid.'],
            ]);
        }

        return $account;
    }

    /**
     * @param  list<array{date?: mixed, amount?: mixed, description?: mixed, reference?: mixed}>  $rows
     * @return list<array{date: string, amount: int, description: string|null, reference: string|null}>
     */
    private function normalizeLines(array $rows, Carbon $from, Carbon $to): array
    {
        $lines = [];

        foreach ($rows as $index => $row) {
            $date = Carbon::parse((string) $row['date'], self::TIMEZONE)->toDateString();

            if ($date < $from->toDateString() || $date > $to->toDateString()) {
                throw ValidationException::withMessages([
                    'lines.'.$index.'.date' => ['The date is outside the statement month.'],
                ]);
            }

            $lines[] = [
                'date' => $date,
                'amount' => (int) $row['amount'],
                'description' => filled($row['description'] ?? null) ? Str::limit(trim((string) $row['description']), 250, '') : null,
                'reference' => filled($row['reference'] ?? null) ? Str::limit(trim((string) $row['reference']), 120, '') : null,
            ];
        }

        return $lines;
    }

    /**
     * Bank CSV export: a date column and either a signed amount or deposit / withdrawal columns, amounts in SAR.
     *
     * @return list<array{date: string, amount: int, description: string|null, reference: string|null}>
     */
    private function parseCsv(UploadedFile $file, Carbon $from, Carbon $to): array
    {
        $path = $file->getRealPath();
        $handle = $path !== false ? fopen($path, 'r') : false;

        if ($handle === false) {
            throw ValidationException::withMessages([
                'file' => ['Unable to open uploaded file.'],
            ]);
        }

        $columns = null;
        $lines = [];
        $errors = [];
        $rowNumber = 0;

        while (($raw = fgetcsv($handle)) !== false) {
            $rowNumber++;

            if ($columns === null) {
                $columns = $this->csvColumns($raw);

                continue;
            }

            if (array_filter($raw, fn ($cell): bool => trim((string) $cell) !== '') === []) {
                continue;
            }

            $date = $this->parseCsvDate((string) ($raw[$columns['date']] ?? ''));
            $amount = $columns['amount'] !== null
                ? $this->parseCsvAmount((string) ($raw[$columns['amount']] ?? ''))
                : $this->depositMinusWithdrawal($raw, $columns);

            if ($date === null) {
                $errors[] = 'Row '.$rowNumber.': invalid date.';
            } elseif ($date < $from->toDateString() || $date > $to->toDateString()) {
                $errors[] = 'Row '.$rowNumber.': the date is outside the statement month.';
            }

            if ($amount === null) {
                $errors[] = 'Row '.$rowNumber.': invalid amount.';
            }

            if ($date === null || $amount === null || $amount === 0) {
                continue;
            }

            $description = $columns['description'] !== null ? trim((string) ($raw[$columns['description']] ?? '')) : '';
            $reference = $columns['reference'] !== null ? trim((string) ($raw[$columns['reference']] ?? '')) : '';

            $lines[] = [
                'date' => $date,
                'amount' => $amount,
                'description' => $description !== '' ? Str::limit($description, 250, '') : null,
                'reference' => $reference !== '' ? Str::limit($reference, 120, '') : null,
            ];

            if (count($lines) > self::MAX_LINES) {
                fclose($handle);
                throw ValidationException::withMessages([
                    'file' => ['Maximum '.self::MAX_LINES.' statement lines allowed.'],
                ]);
            }
        }

        fclose($handle);

        if ($columns === null) {
            throw ValidationException::withMessages([
                'file' => ['The file is empty.'],
            ]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'file' => array_slice($errors, 0, 20),
            ]);
        }

        return $lines;
    }

    /**
     * @param  list<string|null>  $header
     * @return array{date: int, amount: int|null, deposit: int|null, withdrawal: int|null, description: int|null, reference: int|null}
     */
    private function csvColumns(array $header): array
    {
        $normalized = array_map(
            fn ($cell): string => Str::of((string) $cell)->replace("\u{FEFF}", '')->lower()->trim()->toString(),
            $header,
        );

        $columns = [];
        foreach (self::CSV_COLUMNS as $key => $aliases) {
            $position = null;
            foreach ($normalized as $index => $name) {
                if (in_array($name, $aliases, true)) {
                    $position = $index;
                    break;
                }
            }
            $columns[$key] = $position;
        }

        if ($columns['date'] === null || ($columns['amount'] === null && $columns['deposit'] === null && $columns['withdrawal'] === null)) {
            throw ValidationException::withMessages([
                'file' => ['The file needs a date column and an amount column (or deposit / withdrawal columns).'],
            ]);
        }

        return $columns;
    }

    /**
     * @param  list<string|null>  $raw
     * @param  array{deposit: int|null, withdrawal: int|null}  $columns
     */
    private function depositMinusWithdrawal(array $raw, array $columns): ?int
    {
        $deposit = $columns['deposit'] !== null ? trim((string) ($raw[$columns['deposit']] ?? '')) : '';
        $withdrawal = $columns['withdrawal'] !== null ? trim((string) ($raw[$columns['withdrawal']] ?? '')) : '';
        $depositAmount = $deposit === '' ? 0 : $this->parseCsvAmount($deposit);
        $withdrawalAmount = $withdrawal === '' ? 0 : $this->parseCsvAmount($withdrawal);

        if ($depositAmount === null || $withdrawalAmount === null) {
            return null;
        }

        return abs($depositAmount) - abs($withdrawalAmount);
    }

    private function parseCsvAmount(string $value): ?int
    {
        $value = trim($value);
        $negative = str_starts_with($value, '(') && str_ends_with($value, ')');
        $clean = preg_replace('/[^0-9.\-]/', '', str_replace(['٫', ','], ['.', ''], $value)) ?? '';

        if ($clean === '' || ! is_numeric($clean)) {
            return null;
        }

        $halalas = (int) round((float) $clean * 100);

        return $negative ? -abs($halalas) : $halalas;
    }

    private function parseCsvDate(string $value): ?string
    {
        $value = trim($value);

        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value, self::TIMEZONE);
            } catch (InvalidFormatException) {
                continue;
            }

            if ($date instanceof Carbon && $date->format($format) === $value) {
                return $date->toDateString();
            }
        }

        return null;
    }

    private function statementLine(BankReconciliation $reconciliation, int $statementLineId): BankStatementLine
    {
        $line = $reconciliation->lines()->whereKey($statementLineId)->first();

        if ($line === null) {
            throw ValidationException::withMessages([
                'statement_line_id' => ['The selected statement line is invalid.'],
            ]);
        }

        return $line;
    }

    private function assertEditable(User $user, BankReconciliation $reconciliation): void
    {
        $this->assertOwns($user, $reconciliation);
        $this->assertAllBranches($user);

        if ($reconciliation->isClosed()) {
            throw ValidationException::withMessages([
                'reconciliation' => ['This reconciliation is closed.'],
            ]);
        }
    }

    private function assertOwns(User $user, BankReconciliation $reconciliation): void
    {
        if ((int) $reconciliation->subscriber_id !== (int) $user->subscriber_id) {
            abort(404);
        }
    }

    private function assertAllBranches(User $user): void
    {
        if (! $user->hasAllBranchAccess()) {
            abort(403, 'Bank reconciliation requires access to all branches.');
        }
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function monthBounds(string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month, self::TIMEZONE);

        return [$start->copy()->startOfMonth(), $start->copy()->endOfMonth()];
    }

    private function sar(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return $subscriber;
    }
}
