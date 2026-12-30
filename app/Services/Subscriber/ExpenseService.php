<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\ExpenseCategory;
use App\Enums\Subscriber\ExpensePaymentMethod;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Expense;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public function __construct(
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
    ) {}

    /**
     * @param  array{
     *     branch_id?: int|null,
     *     category?: string|null,
     *     from?: string|null,
     *     to?: string|null,
     *     per_page?: int|null
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, Expense>,
     *     kpis: array{
     *         locked_until: string,
     *         total_net: int,
     *         total_tax: int,
     *         total_gross: int,
     *         by_category: list<array{category: string, category_key: string, count: int, net: int, tax: int, total: int}>
     *     }
     * }
     */
    public function list(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);
        [$from, $to] = $this->resolveDateRange($filters);

        $query = Expense::query()
            ->with(['branch'])
            ->where('subscriber_id', $subscriber->id)
            ->whereDate('expense_date', '>=', $from)
            ->whereDate('expense_date', '<=', $to)
            ->orderByDesc('expense_date')
            ->orderByDesc('id');

        $branchIds = $user->scopedBranchIds(filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null);

        if ($branchIds !== null) {
            $query->whereIn('branch_id', $branchIds);
        }

        if (filled($filters['category'] ?? null)) {
            $category = $this->resolveCategory((string) $filters['category']);
            $query->where('category', $category->value);
        }

        /** @var LengthAwarePaginator<int, Expense> $paginator */
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 50));

        return [
            'paginator' => $paginator,
            'kpis' => $this->kpis(
                $subscriber,
                $from,
                $to,
                $branchIds,
            ),
        ];
    }

    public function find(User $user, Expense $expense): Expense
    {
        $this->assertOwns($user, $expense);

        return $expense->loadMissing(['branch', 'creator']);
    }

    /**
     * @param  array{
     *     branch_id: int,
     *     expense_date: string,
     *     category: string,
     *     description?: string|null,
     *     amount: int,
     *     tax?: int|null,
     *     method: string,
     *     reference?: string|null
     * }  $data
     */
    public function create(User $user, array $data): Expense
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchId = (int) $data['branch_id'];
        $this->assertBranchOwned($subscriber, $branchId);
        $this->accountingPeriodGuard->assertOpen($subscriber->id, (string) $data['expense_date'], 'expense_date');

        $amount = (int) $data['amount'];
        $tax = (int) ($data['tax'] ?? 0);
        $category = $this->resolveCategory((string) $data['category']);
        $method = ExpensePaymentMethod::from((string) $data['method']);

        $expense = DB::transaction(function () use ($user, $subscriber, $branchId, $data, $category, $amount, $tax, $method): Expense {
            $expense = Expense::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $branchId,
                'expense_date' => $data['expense_date'],
                'category' => $category,
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'amount' => $amount,
                'tax' => $tax,
                'total' => $amount + $tax,
                'method' => $method,
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'created_by' => $user->id,
            ]);

            $this->journalPostingService->postExpense($expense, $user->id);

            return $expense;
        });

        return $expense->loadMissing(['branch', 'creator']);
    }

    /**
     * @param  array{
     *     branch_id?: int,
     *     expense_date?: string,
     *     category?: string,
     *     description?: string|null,
     *     amount?: int,
     *     tax?: int|null,
     *     method?: string,
     *     reference?: string|null
     * }  $data
     */
    public function update(User $user, Expense $expense, array $data): Expense
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwns($user, $expense);
        $this->accountingPeriodGuard->assertOpen($subscriber->id, $expense->expense_date->toDateString(), 'expense_date');

        if (array_key_exists('expense_date', $data)) {
            $this->accountingPeriodGuard->assertOpen($subscriber->id, (string) $data['expense_date'], 'expense_date');
        }

        if (array_key_exists('branch_id', $data)) {
            $this->assertBranchOwned($subscriber, (int) $data['branch_id']);
            $expense->branch_id = (int) $data['branch_id'];
        }

        if (array_key_exists('expense_date', $data)) {
            $expense->expense_date = $data['expense_date'];
        }

        if (array_key_exists('category', $data)) {
            $expense->category = $this->resolveCategory((string) $data['category']);
        }

        if (array_key_exists('description', $data)) {
            $expense->description = filled($data['description']) ? trim((string) $data['description']) : null;
        }

        if (array_key_exists('amount', $data) || array_key_exists('tax', $data)) {
            $amount = array_key_exists('amount', $data) ? (int) $data['amount'] : (int) $expense->amount;
            $tax = array_key_exists('tax', $data) ? (int) ($data['tax'] ?? 0) : (int) $expense->tax;
            $expense->amount = $amount;
            $expense->tax = $tax;
            $expense->total = $amount + $tax;
        }

        if (array_key_exists('method', $data)) {
            $expense->method = ExpensePaymentMethod::from((string) $data['method']);
        }

        if (array_key_exists('reference', $data)) {
            $expense->reference = filled($data['reference']) ? trim((string) $data['reference']) : null;
        }

        $repost = $expense->isDirty(['branch_id', 'expense_date', 'category', 'amount', 'tax', 'method']);

        DB::transaction(function () use ($user, $expense, $repost): void {
            $expense->save();

            if ($repost) {
                $this->journalPostingService->reverse((int) $expense->subscriber_id, AutoJournalService::SOURCE_EXPENSE, (int) $expense->id, $user->id, 'تعديل المصروف');
                $this->journalPostingService->postExpense($expense, $user->id);
            }
        });

        return $expense->loadMissing(['branch', 'creator']);
    }

    public function delete(User $user, Expense $expense): void
    {
        $this->assertOwns($user, $expense);
        $this->accountingPeriodGuard->assertOpen((int) $expense->subscriber_id, $expense->expense_date->toDateString(), 'expense_date');

        DB::transaction(function () use ($user, $expense): void {
            $this->journalPostingService->reverse((int) $expense->subscriber_id, AutoJournalService::SOURCE_EXPENSE, (int) $expense->id, $user->id, 'حذف المصروف');
            $expense->delete();
        });
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public function categories(): array
    {
        return array_map(
            fn (ExpenseCategory $category): array => [
                'key' => $category->value,
                'label' => $category->labelAr(),
            ],
            ExpenseCategory::cases(),
        );
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return array{
     *     locked_until: string,
     *     total_net: int,
     *     total_tax: int,
     *     total_gross: int,
     *     by_category: list<array{category: string, category_key: string, count: int, net: int, tax: int, total: int}>
     * }
     */
    private function kpis(Subscriber $subscriber, string $from, string $to, ?array $branchIds): array
    {
        $base = DB::table('expenses')
            ->where('subscriber_id', $subscriber->id)
            ->whereDate('expense_date', '>=', $from)
            ->whereDate('expense_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds));

        $totals = (clone $base)
            ->selectRaw('COALESCE(SUM(amount), 0) as total_net')
            ->selectRaw('COALESCE(SUM(tax), 0) as total_tax')
            ->selectRaw('COALESCE(SUM(total), 0) as total_gross')
            ->first();

        $byCategory = (clone $base)
            ->select('category')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('COALESCE(SUM(amount), 0) as net')
            ->selectRaw('COALESCE(SUM(tax), 0) as tax')
            ->selectRaw('COALESCE(SUM(total), 0) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row): array {
                $category = ExpenseCategory::tryFrom((string) $row->category);

                return [
                    'category' => $category?->labelAr() ?? (string) $row->category,
                    'category_key' => $category?->value ?? (string) $row->category,
                    'count' => (int) $row->count,
                    'net' => (int) $row->net,
                    'tax' => (int) $row->tax,
                    'total' => (int) $row->total,
                ];
            })
            ->values()
            ->all();

        return [
            'locked_until' => $this->accountingPeriodGuard->lockedUntil($subscriber->id) ?? '',
            'total_net' => (int) ($totals->total_net ?? 0),
            'total_tax' => (int) ($totals->total_tax ?? 0),
            'total_gross' => (int) ($totals->total_gross ?? 0),
            'by_category' => $byCategory,
        ];
    }

    /**
     * @param  array{from?: string|null, to?: string|null}  $filters
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(array $filters): array
    {
        $tz = 'Asia/Riyadh';
        $today = Carbon::now($tz)->toDateString();
        $monthStart = Carbon::now($tz)->startOfMonth()->toDateString();

        $from = filled($filters['from'] ?? null)
            ? Carbon::parse((string) $filters['from'], $tz)->toDateString()
            : $monthStart;
        $to = filled($filters['to'] ?? null)
            ? Carbon::parse((string) $filters['to'], $tz)->toDateString()
            : $today;

        if ($from > $to) {
            throw ValidationException::withMessages([
                'from' => ['The from date must be on or before the to date.'],
            ]);
        }

        return [$from, $to];
    }

    private function resolveCategory(string $value): ExpenseCategory
    {
        $category = ExpenseCategory::tryFromLabel($value);

        if ($category === null) {
            throw ValidationException::withMessages([
                'category' => ['The selected category is invalid.'],
            ]);
        }

        return $category;
    }

    private function assertOwns(User $user, Expense $expense): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $expense->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
    }

    private function assertBranchOwned(Subscriber $subscriber, int $branchId): void
    {
        $exists = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($branchId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'branch_id' => ['The selected branch is invalid.'],
            ]);
        }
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
