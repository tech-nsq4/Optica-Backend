<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\LedgerAccountType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialStatementService
{
    private const TIMEZONE = 'Asia/Riyadh';

    public const TRIAL_BALANCE = 'trial-balance';

    public const INCOME_STATEMENT = 'income-statement';

    public const BALANCE_SHEET = 'balance-sheet';

    public const STATEMENTS = [self::TRIAL_BALANCE, self::INCOME_STATEMENT, self::BALANCE_SHEET];

    private const COST_OF_SALES_ROLES = [LedgerAccountRole::CostOfSales, LedgerAccountRole::InventoryShortage];

    public function __construct(private AutoJournalService $autoJournalService) {}

    /**
     * @param  array{from?: string|null, to?: string|null, as_of?: string|null, branch_id?: int|null, include_zero?: bool|null}  $filters
     * @return array<string, mixed>
     */
    public function show(User $user, string $statement, array $filters): array
    {
        return match ($statement) {
            self::TRIAL_BALANCE => $this->trialBalance($user, $filters),
            self::INCOME_STATEMENT => $this->incomeStatement($user, $filters),
            self::BALANCE_SHEET => $this->balanceSheet($user, $filters),
            default => abort(404),
        };
    }

    /**
     * @param  array{from?: string|null, to?: string|null, branch_id?: int|null, include_zero?: bool|null}  $filters
     * @return array<string, mixed>
     */
    public function trialBalance(User $user, array $filters): array
    {
        $subscriber = $this->subscriberOrFail($user);
        [$from, $to] = $this->resolveRange($filters);
        $branchIds = $this->allowedBranchIds($user, $subscriber, $this->requestedBranchId($filters));
        $accounts = $this->accounts($subscriber);
        $totals = $this->accountTotals($subscriber->id, $branchIds, $from, $to);
        $rolledUp = $this->rollUp($accounts, $totals);
        $includeZero = (bool) ($filters['include_zero'] ?? false);

        $rows = [];
        foreach ($accounts as $account) {
            $sums = $rolledUp[$account->id];
            $opening = $sums['opening_debit'] - $sums['opening_credit'];
            $closing = $opening + $sums['period_debit'] - $sums['period_credit'];
            $row = [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type->value,
                'parent_id' => $account->parent_id,
                'group' => (bool) $account->is_group,
                'depth' => $this->depth($account, $accounts),
                'opening_debit' => max($opening, 0),
                'opening_credit' => max(-$opening, 0),
                'period_debit' => $sums['period_debit'],
                'period_credit' => $sums['period_credit'],
                'closing_debit' => max($closing, 0),
                'closing_credit' => max(-$closing, 0),
            ];

            if (! $includeZero && $this->isZeroRow($row)) {
                continue;
            }

            $rows[] = $row;
        }

        $grand = ['opening_debit' => 0, 'opening_credit' => 0, 'period_debit' => 0, 'period_credit' => 0, 'closing_debit' => 0, 'closing_credit' => 0];
        foreach ($totals as $sums) {
            $opening = $sums['opening_debit'] - $sums['opening_credit'];
            $closing = $opening + $sums['period_debit'] - $sums['period_credit'];
            $grand['opening_debit'] += max($opening, 0);
            $grand['opening_credit'] += max(-$opening, 0);
            $grand['period_debit'] += $sums['period_debit'];
            $grand['period_credit'] += $sums['period_credit'];
            $grand['closing_debit'] += max($closing, 0);
            $grand['closing_credit'] += max(-$closing, 0);
        }

        return array_merge($this->meta($subscriber, $branchIds, ['from' => $from, 'to' => $to]), [
            'rows' => $rows,
            'totals' => $grand,
            'balanced' => $grand['opening_debit'] === $grand['opening_credit']
                && $grand['period_debit'] === $grand['period_credit']
                && $grand['closing_debit'] === $grand['closing_credit'],
        ]);
    }

    /**
     * @param  array{from?: string|null, to?: string|null, branch_id?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function incomeStatement(User $user, array $filters): array
    {
        $subscriber = $this->subscriberOrFail($user);
        [$from, $to] = $this->resolveRange($filters);
        $branchIds = $this->allowedBranchIds($user, $subscriber, $this->requestedBranchId($filters));
        $accounts = $this->accounts($subscriber);
        $totals = $this->accountTotals($subscriber->id, $branchIds, $from, $to, excludeYearClosing: true);

        $sections = ['revenue' => [], 'cost_of_sales' => [], 'expenses' => []];
        foreach ($accounts as $account) {
            $sums = $totals[$account->id] ?? null;
            if ($sums === null) {
                continue;
            }

            $section = match (true) {
                $account->type === LedgerAccountType::Revenue => 'revenue',
                $account->type === LedgerAccountType::Expense && in_array($account->role, self::COST_OF_SALES_ROLES, true) => 'cost_of_sales',
                $account->type === LedgerAccountType::Expense => 'expenses',
                default => null,
            };

            if ($section === null) {
                continue;
            }

            $amount = $section === 'revenue'
                ? $sums['period_credit'] - $sums['period_debit']
                : $sums['period_debit'] - $sums['period_credit'];

            if ($amount !== 0) {
                $sections[$section][] = $this->statementLine($account, $amount, $accounts);
            }
        }

        $revenue = $this->sumLines($sections['revenue']);
        $costOfSales = $this->sumLines($sections['cost_of_sales']);
        $expenses = $this->sumLines($sections['expenses']);
        $grossProfit = $revenue - $costOfSales;

        return array_merge($this->meta($subscriber, $branchIds, ['from' => $from, 'to' => $to]), [
            'revenue' => ['lines' => $sections['revenue'], 'total' => $revenue],
            'cost_of_sales' => ['lines' => $sections['cost_of_sales'], 'total' => $costOfSales],
            'gross_profit' => $grossProfit,
            'expenses' => ['lines' => $sections['expenses'], 'total' => $expenses],
            'net_profit' => $grossProfit - $expenses,
        ]);
    }

    /**
     * @param  array{as_of?: string|null, to?: string|null, branch_id?: int|null}  $filters
     * @return array<string, mixed>
     */
    public function balanceSheet(User $user, array $filters): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $asOf = $this->parseDate($filters['as_of'] ?? $filters['to'] ?? null) ?? Carbon::now(self::TIMEZONE)->toDateString();
        $branchIds = $this->allowedBranchIds($user, $subscriber, $this->requestedBranchId($filters));
        $accounts = $this->accounts($subscriber);
        $totals = $this->accountTotals($subscriber->id, $branchIds, null, $asOf);

        $sections = ['assets' => [], 'liabilities' => [], 'equity' => []];
        $unclosedEarnings = 0;

        foreach ($accounts as $account) {
            $sums = $totals[$account->id] ?? null;
            if ($sums === null) {
                continue;
            }

            $debitMinusCredit = $sums['period_debit'] - $sums['period_credit'];

            if ($account->type === LedgerAccountType::Revenue || $account->type === LedgerAccountType::Expense) {
                $unclosedEarnings -= $debitMinusCredit;
            }

            $section = match ($account->type) {
                LedgerAccountType::Asset => 'assets',
                LedgerAccountType::Liability => 'liabilities',
                LedgerAccountType::Equity => 'equity',
                default => null,
            };

            if ($section === null) {
                continue;
            }

            $amount = $section === 'assets' ? $debitMinusCredit : -$debitMinusCredit;
            if ($amount !== 0) {
                $sections[$section][] = $this->statementLine($account, $amount, $accounts);
            }
        }

        $totalAssets = $this->sumLines($sections['assets']);
        $totalLiabilities = $this->sumLines($sections['liabilities']);
        $totalEquity = $this->sumLines($sections['equity']) + $unclosedEarnings;
        $liabilitiesAndEquity = $totalLiabilities + $totalEquity;

        return array_merge($this->meta($subscriber, $branchIds, ['as_of' => $asOf]), [
            'assets' => ['lines' => $sections['assets'], 'total' => $totalAssets],
            'liabilities' => ['lines' => $sections['liabilities'], 'total' => $totalLiabilities],
            'equity' => [
                'lines' => $sections['equity'],
                'unclosed_earnings' => $unclosedEarnings,
                'total' => $totalEquity,
            ],
            'total_liabilities_and_equity' => $liabilitiesAndEquity,
            'difference' => $totalAssets - $liabilitiesAndEquity,
            'balanced' => $totalAssets === $liabilitiesAndEquity,
        ]);
    }

    /**
     * @param  array{from?: string|null, to?: string|null, as_of?: string|null, branch_id?: int|null, include_zero?: bool|null}  $filters
     */
    public function export(User $user, string $statement, array $filters): StreamedResponse
    {
        $data = $this->show($user, $statement, $filters);
        $rows = match ($statement) {
            self::TRIAL_BALANCE => $this->trialBalanceCsvRows($data),
            self::INCOME_STATEMENT => $this->incomeStatementCsvRows($data),
            default => $this->balanceSheetCsvRows($data),
        };

        $filename = sprintf(
            'opticflow-%s-%s.csv',
            $statement,
            $statement === self::BALANCE_SHEET ? $data['as_of'] : $data['from'].'-'.$data['to'],
        );

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<list<string|int>>
     */
    private function trialBalanceCsvRows(array $data): array
    {
        $rows = [
            ['ميزان المراجعة', $data['from'].' - '.$data['to']],
            ['الكود', 'الحساب', 'مدين أول الفترة', 'دائن أول الفترة', 'مدين الحركة', 'دائن الحركة', 'مدين آخر الفترة', 'دائن آخر الفترة'],
        ];

        foreach ($data['rows'] as $row) {
            $rows[] = [
                $row['code'],
                str_repeat('  ', $row['depth']).$row['name'],
                $this->riyals($row['opening_debit']),
                $this->riyals($row['opening_credit']),
                $this->riyals($row['period_debit']),
                $this->riyals($row['period_credit']),
                $this->riyals($row['closing_debit']),
                $this->riyals($row['closing_credit']),
            ];
        }

        $totals = $data['totals'];
        $rows[] = [
            '',
            'الإجمالي',
            $this->riyals($totals['opening_debit']),
            $this->riyals($totals['opening_credit']),
            $this->riyals($totals['period_debit']),
            $this->riyals($totals['period_credit']),
            $this->riyals($totals['closing_debit']),
            $this->riyals($totals['closing_credit']),
        ];

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<list<string|int>>
     */
    private function incomeStatementCsvRows(array $data): array
    {
        $rows = [
            ['قائمة الدخل', $data['from'].' - '.$data['to']],
            ['الكود', 'البند', 'المبلغ'],
        ];

        foreach ([
            'revenue' => 'إجمالي الإيرادات',
            'cost_of_sales' => 'إجمالي تكلفة المبيعات',
        ] as $section => $label) {
            $rows = [...$rows, ...$this->sectionCsvRows($data[$section]['lines'])];
            $rows[] = ['', $label, $this->riyals($data[$section]['total'])];
        }

        $rows[] = ['', 'مجمل الربح', $this->riyals($data['gross_profit'])];
        $rows = [...$rows, ...$this->sectionCsvRows($data['expenses']['lines'])];
        $rows[] = ['', 'إجمالي المصروفات', $this->riyals($data['expenses']['total'])];
        $rows[] = ['', 'صافي الربح', $this->riyals($data['net_profit'])];

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<list<string|int>>
     */
    private function balanceSheetCsvRows(array $data): array
    {
        $rows = [
            ['المركز المالي', 'في '.$data['as_of']],
            ['الكود', 'البند', 'المبلغ'],
        ];

        $rows = [...$rows, ...$this->sectionCsvRows($data['assets']['lines'])];
        $rows[] = ['', 'إجمالي الأصول', $this->riyals($data['assets']['total'])];
        $rows = [...$rows, ...$this->sectionCsvRows($data['liabilities']['lines'])];
        $rows[] = ['', 'إجمالي الخصوم', $this->riyals($data['liabilities']['total'])];
        $rows = [...$rows, ...$this->sectionCsvRows($data['equity']['lines'])];
        $rows[] = ['', 'أرباح (خسائر) لم تُقفل', $this->riyals($data['equity']['unclosed_earnings'])];
        $rows[] = ['', 'إجمالي حقوق الملكية', $this->riyals($data['equity']['total'])];
        $rows[] = ['', 'إجمالي الخصوم وحقوق الملكية', $this->riyals($data['total_liabilities_and_equity'])];

        return $rows;
    }

    /**
     * @param  list<array{code: string, name: string, amount: int}>  $lines
     * @return list<list<string>>
     */
    private function sectionCsvRows(array $lines): array
    {
        return array_map(fn (array $line): array => [$line['code'], $line['name'], $this->riyals($line['amount'])], $lines);
    }

    private function riyals(int $halalas): string
    {
        return number_format($halalas / 100, 2, '.', '');
    }

    /**
     * @return Collection<int, LedgerAccount>
     */
    private function accounts(Subscriber $subscriber): Collection
    {
        $this->autoJournalService->ensureSystemAccounts($subscriber->id);

        return LedgerAccount::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderBy('sort')
            ->orderBy('code')
            ->get()
            ->keyBy('id');
    }

    /**
     * Debit and credit sums per account, split at $from; MySQL columns are unsigned so netting happens in PHP.
     *
     * @param  list<int>|null  $branchIds
     * @return array<int, array{opening_debit: int, opening_credit: int, period_debit: int, period_credit: int}>
     */
    private function accountTotals(int $subscriberId, ?array $branchIds, ?string $from, string $to, bool $excludeYearClosing = false): array
    {
        $splitDate = $from ?? '1000-01-01';

        return DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.subscriber_id', $subscriberId)
            ->whereNull('je.voided_at')
            ->whereDate('je.entry_date', '<=', $to)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('je.branch_id', $branchIds))
            ->when($excludeYearClosing, fn ($query) => $query->where(fn ($inner) => $inner
                ->whereNull('je.source_type')
                ->orWhere('je.source_type', '!=', AutoJournalService::SOURCE_YEAR_CLOSING)))
            ->groupBy('jl.account_id')
            ->selectRaw(
                'jl.account_id,
                COALESCE(SUM(CASE WHEN DATE(je.entry_date) < ? THEN jl.debit ELSE 0 END), 0) as opening_debit,
                COALESCE(SUM(CASE WHEN DATE(je.entry_date) < ? THEN jl.credit ELSE 0 END), 0) as opening_credit,
                COALESCE(SUM(CASE WHEN DATE(je.entry_date) >= ? THEN jl.debit ELSE 0 END), 0) as period_debit,
                COALESCE(SUM(CASE WHEN DATE(je.entry_date) >= ? THEN jl.credit ELSE 0 END), 0) as period_credit',
                [$splitDate, $splitDate, $splitDate, $splitDate],
            )
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->account_id => [
                'opening_debit' => (int) $row->opening_debit,
                'opening_credit' => (int) $row->opening_credit,
                'period_debit' => (int) $row->period_debit,
                'period_credit' => (int) $row->period_credit,
            ]])
            ->all();
    }

    /**
     * @param  Collection<int, LedgerAccount>  $accounts
     * @param  array<int, array{opening_debit: int, opening_credit: int, period_debit: int, period_credit: int}>  $totals
     * @return array<int, array{opening_debit: int, opening_credit: int, period_debit: int, period_credit: int}>
     */
    private function rollUp(Collection $accounts, array $totals): array
    {
        $zero = ['opening_debit' => 0, 'opening_credit' => 0, 'period_debit' => 0, 'period_credit' => 0];
        $rolled = $accounts->map(fn (): array => $zero)->all();

        foreach ($totals as $accountId => $sums) {
            $current = $accounts->get($accountId);
            $visited = [];
            while ($current !== null && ! isset($visited[$current->id])) {
                $visited[$current->id] = true;
                foreach ($sums as $key => $value) {
                    $rolled[$current->id][$key] += $value;
                }
                $current = $current->parent_id !== null ? $accounts->get($current->parent_id) : null;
            }
        }

        return $rolled;
    }

    /**
     * @param  Collection<int, LedgerAccount>  $accounts
     */
    private function depth(LedgerAccount $account, Collection $accounts): int
    {
        $depth = 0;
        $parentId = $account->parent_id;
        while ($parentId !== null && $depth < 10 && $accounts->has($parentId)) {
            $depth++;
            $parentId = $accounts->get($parentId)->parent_id;
        }

        return $depth;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isZeroRow(array $row): bool
    {
        return $row['opening_debit'] === 0 && $row['opening_credit'] === 0
            && $row['period_debit'] === 0 && $row['period_credit'] === 0;
    }

    /**
     * @param  Collection<int, LedgerAccount>  $accounts
     * @return array{account_id: int, code: string, name: string, parent_code: string|null, parent_name: string|null, amount: int}
     */
    private function statementLine(LedgerAccount $account, int $amount, Collection $accounts): array
    {
        $parent = $account->parent_id !== null ? $accounts->get($account->parent_id) : null;

        return [
            'account_id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'parent_code' => $parent?->code,
            'parent_name' => $parent?->name,
            'amount' => $amount,
        ];
    }

    /**
     * @param  list<array{amount: int}>  $lines
     */
    private function sumLines(array $lines): int
    {
        return array_sum(array_column($lines, 'amount'));
    }

    /**
     * @param  list<int>|null  $branchIds
     * @param  array<string, string>  $range
     * @return array<string, mixed>
     */
    private function meta(Subscriber $subscriber, ?array $branchIds, array $range): array
    {
        return array_merge($range, [
            'branch_ids' => $branchIds,
            'auto_journal_started' => $subscriber->auto_journal_started_at !== null,
            'auto_journal_started_at' => $subscriber->auto_journal_started_at?->toIso8601String(),
            'currency' => 'SAR',
            'amounts_unit' => 'halalas',
        ]);
    }

    /**
     * @param  array{from?: string|null, to?: string|null}  $filters
     * @return array{0: string, 1: string}
     */
    private function resolveRange(array $filters): array
    {
        $from = $this->parseDate($filters['from'] ?? null) ?? Carbon::now(self::TIMEZONE)->startOfYear()->toDateString();
        $to = $this->parseDate($filters['to'] ?? null) ?? Carbon::now(self::TIMEZONE)->toDateString();

        if ($from > $to) {
            throw ValidationException::withMessages([
                'from' => ['The from date must be on or before the to date.'],
            ]);
        }

        return [$from, $to];
    }

    private function parseDate(?string $value): ?string
    {
        return filled($value) ? Carbon::parse($value, self::TIMEZONE)->toDateString() : null;
    }

    /**
     * @param  array{branch_id?: int|null}  $filters
     */
    private function requestedBranchId(array $filters): ?int
    {
        return filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null;
    }

    /**
     * @return list<int>|null
     */
    private function allowedBranchIds(User $user, Subscriber $subscriber, ?int $requestedBranchId): ?array
    {
        $allowed = $user->visibleBranchIds();

        if ($requestedBranchId === null) {
            return $allowed;
        }

        $belongs = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($requestedBranchId)
            ->exists();

        if (! $belongs) {
            throw ValidationException::withMessages([
                'branch_id' => ['The selected branch is invalid.'],
            ]);
        }

        if ($allowed !== null && ! in_array($requestedBranchId, $allowed, true)) {
            throw ValidationException::withMessages([
                'branch_id' => ['You do not have access to this branch.'],
            ]);
        }

        return [$requestedBranchId];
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
