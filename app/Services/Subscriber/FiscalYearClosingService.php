<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\LedgerAccountType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\FiscalYearClosing;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes a fiscal year by moving each branch's revenue and expense balances to retained earnings.
 */
class FiscalYearClosingService
{
    private const TIMEZONE = 'Asia/Riyadh';

    public function __construct(
        private AutoJournalService $autoJournalService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    /**
     * @return array{closings: Collection<int, FiscalYearClosing>, closed_through: string|null, next_year: int|null}
     */
    public function index(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $closedThrough = $this->fiscalYearGuard->closedThrough($subscriber->id);

        return [
            'closings' => FiscalYearClosing::query()
                ->with(['closer', 'reopener'])
                ->where('subscriber_id', $subscriber->id)
                ->orderByDesc('year')
                ->orderByDesc('id')
                ->get(),
            'closed_through' => $closedThrough,
            'next_year' => $this->nextClosableYear($subscriber->id, $closedThrough),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(User $user, int $year): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertClosable($subscriber->id, $year);

        $branches = Branch::withTrashed()
            ->where('subscriber_id', $subscriber->id)
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $summaries = [];
        foreach ($this->profitAndLossBalances($subscriber->id, $year)->groupBy('branch_id') as $branchId => $rows) {
            $revenue = 0;
            $expenses = 0;
            foreach ($rows as $row) {
                if ($row->type === LedgerAccountType::Revenue->value) {
                    $revenue += (int) $row->credit - (int) $row->debit;
                } else {
                    $expenses += (int) $row->debit - (int) $row->credit;
                }
            }

            $branch = $branches->get((int) $branchId);
            $summaries[] = [
                'branch_id' => (int) $branchId,
                'code' => $branch?->code,
                'name' => $branch?->name,
                'revenue' => $revenue,
                'expenses' => $expenses,
                'net_profit' => $revenue - $expenses,
            ];
        }

        $this->autoJournalService->ensureSystemAccounts($subscriber->id);
        $retainedEarnings = LedgerAccount::query()->findOrFail(
            $this->autoJournalService->accountFor($subscriber->id, LedgerAccountRole::RetainedEarnings),
        );

        return [
            'year' => $year,
            'from' => $year.'-01-01',
            'to' => $year.'-12-31',
            'branches' => $summaries,
            'revenue' => array_sum(array_column($summaries, 'revenue')),
            'expenses' => array_sum(array_column($summaries, 'expenses')),
            'net_profit' => array_sum(array_column($summaries, 'net_profit')),
            'retained_earnings_account' => [
                'id' => $retainedEarnings->id,
                'code' => $retainedEarnings->code,
                'name' => $retainedEarnings->name,
            ],
        ];
    }

    public function close(User $user, int $year): FiscalYearClosing
    {
        $subscriber = $this->subscriberOrFail($user);

        if (! $user->hasAllBranchAccess()) {
            abort(403, 'Closing a fiscal year requires access to all branches.');
        }

        $this->assertClosable($subscriber->id, $year);

        $closing = DB::transaction(function () use ($subscriber, $user, $year): FiscalYearClosing {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();
            $this->assertClosable($subscriber->id, $year);

            $retainedEarningsId = $this->autoJournalService->accountFor($subscriber->id, LedgerAccountRole::RetainedEarnings);

            $closing = FiscalYearClosing::query()->create([
                'subscriber_id' => $subscriber->id,
                'year' => $year,
                'closed_through' => $year.'-12-31',
                'net_profit' => 0,
                'closed_by' => $user->id,
                'closed_at' => now(),
            ]);

            $netProfit = 0;
            foreach ($this->profitAndLossBalances($subscriber->id, $year)->groupBy('branch_id') as $branchId => $rows) {
                $lines = [];
                $debitMinusCreditTotal = 0;

                foreach ($rows as $row) {
                    $debitMinusCredit = (int) $row->debit - (int) $row->credit;
                    if ($debitMinusCredit === 0) {
                        continue;
                    }

                    $lines[] = ['account' => (int) $row->account_id, 'credit' => $debitMinusCredit, 'description' => 'إقفال رصيد الحساب'];
                    $debitMinusCreditTotal += $debitMinusCredit;
                }

                if ($lines === []) {
                    continue;
                }

                $lines[] = ['account' => $retainedEarningsId, 'debit' => $debitMinusCreditTotal, 'description' => 'صافي نتيجة السنة '.$year];
                $netProfit -= $debitMinusCreditTotal;

                $this->autoJournalService->record(
                    subscriberId: $subscriber->id,
                    branchId: (int) $branchId,
                    date: $year.'-12-31',
                    sourceType: AutoJournalService::SOURCE_YEAR_CLOSING,
                    sourceId: $closing->id,
                    notes: 'إقفال السنة المالية '.$year,
                    lines: $lines,
                    userId: $user->id,
                );
            }

            $closing->update(['net_profit' => $netProfit]);

            return $closing;
        });

        return $closing->load(['closer', 'reopener', 'entries']);
    }

    public function reopen(User $user, FiscalYearClosing $closing, ?string $reason): FiscalYearClosing
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $closing->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if (! $user->isOwner()) {
            abort(403, 'Only the account owner can reopen a closed fiscal year.');
        }

        if (! $closing->isActive()) {
            throw ValidationException::withMessages([
                'closing' => ['This fiscal year is already reopened.'],
            ]);
        }

        $latestYear = (int) FiscalYearClosing::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereNull('reopened_at')
            ->max('year');

        if ($closing->year !== $latestYear) {
            throw ValidationException::withMessages([
                'closing' => ['Reopen fiscal year '.$latestYear.' first.'],
            ]);
        }

        DB::transaction(function () use ($closing, $user, $reason): void {
            JournalEntry::query()
                ->where('subscriber_id', $closing->subscriber_id)
                ->where('source_type', AutoJournalService::SOURCE_YEAR_CLOSING)
                ->where('source_id', $closing->id)
                ->whereNull('voided_at')
                ->update([
                    'voided_at' => now(),
                    'void_reason' => trim('إلغاء إقفال السنة '.$closing->year.($reason !== null && $reason !== '' ? ' - '.$reason : '')),
                ]);

            $closing->update([
                'reopened_at' => now(),
                'reopened_by' => $user->id,
                'reopen_reason' => $reason,
            ]);
        });

        return $closing->refresh()->load(['closer', 'reopener', 'entries']);
    }

    private function assertClosable(int $subscriberId, int $year): void
    {
        $yearEnd = $year.'-12-31';

        if ($yearEnd >= Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                'year' => ['Fiscal year '.$year.' has not ended yet.'],
            ]);
        }

        $closedThrough = $this->fiscalYearGuard->closedThrough($subscriberId);

        if ($closedThrough !== null && $yearEnd <= $closedThrough) {
            throw ValidationException::withMessages([
                'year' => ['Fiscal year '.$year.' is already closed.'],
            ]);
        }

        $earliestOpen = $this->profitAndLossQuery($subscriberId)
            ->whereDate('je.entry_date', '<', $year.'-01-01')
            ->when($closedThrough !== null, fn ($query) => $query->whereDate('je.entry_date', '>', $closedThrough))
            ->min('je.entry_date');

        if ($earliestOpen !== null) {
            throw ValidationException::withMessages([
                'year' => ['Close fiscal year '.Carbon::parse($earliestOpen)->year.' first.'],
            ]);
        }
    }

    private function nextClosableYear(int $subscriberId, ?string $closedThrough): ?int
    {
        if ($closedThrough !== null) {
            $year = Carbon::parse($closedThrough)->year + 1;
        } else {
            $earliest = JournalEntry::query()
                ->where('subscriber_id', $subscriberId)
                ->whereNull('voided_at')
                ->min('entry_date');

            if ($earliest === null) {
                return null;
            }

            $year = Carbon::parse($earliest)->year;
        }

        return $year.'-12-31' < Carbon::now(self::TIMEZONE)->toDateString() ? $year : null;
    }

    /**
     * @return Collection<int, object{branch_id: int, account_id: int, type: string, debit: int|string, credit: int|string}>
     */
    private function profitAndLossBalances(int $subscriberId, int $year): Collection
    {
        return $this->profitAndLossQuery($subscriberId)
            ->whereDate('je.entry_date', '>=', $year.'-01-01')
            ->whereDate('je.entry_date', '<=', $year.'-12-31')
            ->groupBy('je.branch_id', 'jl.account_id', 'la.type')
            ->orderBy('je.branch_id')
            ->orderBy('jl.account_id')
            ->selectRaw('je.branch_id, jl.account_id, la.type, COALESCE(SUM(jl.debit), 0) as debit, COALESCE(SUM(jl.credit), 0) as credit')
            ->get();
    }

    private function profitAndLossQuery(int $subscriberId): Builder
    {
        return DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('ledger_accounts as la', 'la.id', '=', 'jl.account_id')
            ->where('je.subscriber_id', $subscriberId)
            ->whereNull('je.voided_at')
            ->whereIn('la.type', [LedgerAccountType::Revenue->value, LedgerAccountType::Expense->value]);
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
