<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\EmployeeAdvance;
use App\Models\Subscriber\PayrollLine;
use App\Models\Subscriber\PayrollRun;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly payroll per branch (salary + commission − advance deduction), its payment, and employee advances.
 */
class PayrollService
{
    private const TIMEZONE = 'Asia/Riyadh';

    /**
     * Day of the month from which the current month's payroll can be recorded (shops paying before month end).
     */
    private const EARLY_RECORD_DAY = 25;

    private const RUN_RELATIONS = ['branch', 'lines.employee', 'creator', 'payer', 'canceller'];

    private const ADVANCE_RELATIONS = ['branch', 'employee', 'creator', 'voider'];

    public function __construct(
        private AutoJournalService $autoJournalService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    /**
     * @param  array{branch_id?: int|null, year?: int|null}  $filters
     * @return Collection<int, PayrollRun>
     */
    public function index(User $user, array $filters = []): Collection
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchIds = $this->allowedBranchIds($user, $subscriber, $filters['branch_id'] ?? null);

        return PayrollRun::query()
            ->with(self::RUN_RELATIONS)
            ->where('subscriber_id', $subscriber->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when(filled($filters['year'] ?? null), fn ($query) => $query->where('month', 'like', (int) $filters['year'].'-%'))
            ->orderByDesc('month')
            ->orderBy('branch_id')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return array{branch_id: int, month: string, period_from: string, period_to: string, accrual_date: string, commission_from: string, commission_through: string|null, lines: list<array<string, mixed>>, totals: array{salary: int, commission: int, advance_deduction: int, net: int}}
     */
    public function preview(User $user, int $branchId, string $month): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->allowedBranchIds($user, $subscriber, $branchId);
        [$from, $to] = $this->monthBounds($month);
        $this->assertCanRecord($subscriber->id, $branchId, $month, $to);

        $window = $this->commissionWindow($subscriber->id, $branchId, $from, $to);
        $lines = $this->draftLines($subscriber->id, $branchId, $window, []);

        return [
            'branch_id' => $branchId,
            'month' => $month,
            'period_from' => $from->toDateString(),
            'period_to' => $to->toDateString(),
            'accrual_date' => $this->accrualDateFor($to),
            'commission_from' => $window[0]->copy()->timezone(self::TIMEZONE)->toDateString(),
            'commission_through' => $window[2]?->toIso8601String(),
            'lines' => $lines,
            'totals' => $this->totals($lines),
        ];
    }

    /**
     * @param  array{branch_id: int, month: string, lines?: list<array{user_id: int, salary?: int|null, advance_deduction?: int|null}>}  $data
     */
    public function create(User $user, array $data): PayrollRun
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchId = (int) $data['branch_id'];
        $month = (string) $data['month'];
        $this->allowedBranchIds($user, $subscriber, $branchId);
        [$from, $to] = $this->monthBounds($month);

        $run = DB::transaction(function () use ($user, $subscriber, $branchId, $month, $from, $to, $data): PayrollRun {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();
            $this->assertCanRecord($subscriber->id, $branchId, $month, $to);

            $window = $this->commissionWindow($subscriber->id, $branchId, $from, $to);
            $lines = array_values(array_filter(
                $this->draftLines($subscriber->id, $branchId, $window, $data['lines'] ?? []),
                fn (array $line): bool => $line['salary'] !== 0 || $line['commission'] !== 0 || $line['advance_deduction'] !== 0,
            ));

            if ($lines === []) {
                throw ValidationException::withMessages([
                    'month' => ['There are no salaries or commissions to record for this month.'],
                ]);
            }

            $totals = $this->totals($lines);

            $run = PayrollRun::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $branchId,
                'month' => $month,
                'period_from' => $from->toDateString(),
                'period_to' => $to->toDateString(),
                'commission_through' => $window[2],
                'total_salary' => $totals['salary'],
                'total_commission' => $totals['commission'],
                'total_deduction' => $totals['advance_deduction'],
                'total_net' => $totals['net'],
                'created_by' => $user->id,
            ]);

            foreach ($lines as $line) {
                PayrollLine::query()->create([
                    'payroll_run_id' => $run->id,
                    'user_id' => $line['user_id'],
                    'salary' => $line['salary'],
                    'commission' => $line['commission'],
                    'advance_deduction' => $line['advance_deduction'],
                    'net' => $line['net'],
                ]);
            }

            $this->autoJournalService->post(
                subscriberId: $subscriber->id,
                branchId: $branchId,
                date: $run->accrualDate(),
                sourceType: AutoJournalService::SOURCE_PAYROLL,
                sourceId: (int) $run->id,
                notes: 'استحقاق رواتب وعمولات شهر '.$month,
                lines: [
                    ['account' => LedgerAccountRole::ExpenseSalaries, 'debit' => $totals['salary'], 'description' => 'رواتب شهر '.$month],
                    ['account' => LedgerAccountRole::ExpenseCommissions, 'debit' => $totals['commission'], 'description' => 'عمولات مبيعات شهر '.$month],
                    ['account' => LedgerAccountRole::EmployeeAdvances, 'credit' => $totals['advance_deduction'], 'description' => 'خصم سلف الموظفين'],
                    ['account' => LedgerAccountRole::SalariesPayable, 'credit' => $totals['net'], 'description' => 'صافي المستحق للموظفين'],
                ],
                userId: $user->id,
            );

            return $run;
        });

        return $run->load(self::RUN_RELATIONS);
    }

    /**
     * @param  array{account: string, paid_at: string, reference?: string|null}  $data
     */
    public function pay(User $user, PayrollRun $run, array $data): PayrollRun
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsRun($subscriber, $run);
        $this->allowedBranchIds($user, $subscriber, (int) $run->branch_id);

        $account = TreasuryAccount::from((string) $data['account']);
        $paidAt = $this->parseDate((string) $data['paid_at']);

        DB::transaction(function () use ($user, $subscriber, $run, $account, $paidAt, $data): void {
            $run = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if ($run->status() !== 'accrued') {
                throw ValidationException::withMessages([
                    'payroll' => ['Only an accrued, unpaid payroll can be paid.'],
                ]);
            }

            if ((int) $run->total_net <= 0) {
                throw ValidationException::withMessages([
                    'payroll' => ['There is nothing to pay on this payroll.'],
                ]);
            }

            if ($paidAt < $run->period_from->copy()->day(self::EARLY_RECORD_DAY)->toDateString()) {
                throw ValidationException::withMessages([
                    'paid_at' => ['The payment date cannot be before day '.self::EARLY_RECORD_DAY.' of the payroll month.'],
                ]);
            }

            $this->assertNotFuture($paidAt, 'paid_at');
            $this->assertPostable($subscriber->id, $paidAt, 'paid_at');

            $run->forceFill([
                'paid_at' => $paidAt,
                'payment_account' => $account,
                'payment_reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'paid_by' => $user->id,
            ])->save();

            $this->autoJournalService->post(
                subscriberId: $subscriber->id,
                branchId: (int) $run->branch_id,
                date: $paidAt,
                sourceType: AutoJournalService::SOURCE_PAYROLL_PAYMENT,
                sourceId: (int) $run->id,
                notes: 'صرف رواتب شهر '.$run->month,
                lines: [
                    ['account' => LedgerAccountRole::SalariesPayable, 'debit' => (int) $run->total_net, 'description' => 'صرف صافي الرواتب'],
                    ['account' => $account, 'credit' => (int) $run->total_net, 'description' => 'صرف رواتب شهر '.$run->month],
                ],
                userId: $user->id,
            );
        });

        return $run->refresh()->load(self::RUN_RELATIONS);
    }

    public function cancel(User $user, PayrollRun $run, ?string $reason): PayrollRun
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsRun($subscriber, $run);
        $this->allowedBranchIds($user, $subscriber, (int) $run->branch_id);

        if ($run->cancelled_at !== null) {
            throw ValidationException::withMessages([
                'payroll' => ['This payroll is already cancelled.'],
            ]);
        }

        $this->assertCommissionsNotCarried($run);
        $this->assertPostable($subscriber->id, $run->accrualDate(), 'payroll');
        if ($run->paid_at !== null) {
            $this->assertPostable($subscriber->id, $run->paid_at->toDateString(), 'payroll');
        }

        $reason = filled($reason) ? trim((string) $reason) : null;

        DB::transaction(function () use ($user, $run, $reason): void {
            $run->forceFill([
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ])->save();

            $this->autoJournalService->reverse((int) $run->subscriber_id, AutoJournalService::SOURCE_PAYROLL_PAYMENT, (int) $run->id, $user->id, $reason ?? 'إلغاء صرف الرواتب');
            $this->autoJournalService->reverse((int) $run->subscriber_id, AutoJournalService::SOURCE_PAYROLL, (int) $run->id, $user->id, $reason ?? 'إلغاء كشف الرواتب');
        });

        return $run->refresh()->load(self::RUN_RELATIONS);
    }

    /**
     * @param  array{branch_id?: int|null, user_id?: int|null}  $filters
     * @return array{balances: list<array<string, mixed>>, advances: Collection<int, EmployeeAdvance>}
     */
    public function advances(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchIds = $this->allowedBranchIds($user, $subscriber, $filters['branch_id'] ?? null);
        $employeeId = filled($filters['user_id'] ?? null) ? (int) $filters['user_id'] : null;

        $balances = $this->advanceBalances($subscriber->id, $branchIds, $employeeId);
        $names = User::query()->whereIn('id', array_unique(array_column($balances, 'user_id')))->pluck('name', 'id');
        $branches = Branch::withTrashed()->whereIn('id', array_unique(array_column($balances, 'branch_id')))->get(['id', 'code', 'name'])->keyBy('id');

        $rows = array_values(array_map(fn (array $row): array => [
            'user_id' => $row['user_id'],
            'name' => $names->get($row['user_id']),
            'branch_id' => $row['branch_id'],
            'branch' => $branches->has($row['branch_id']) ? [
                'id' => $row['branch_id'],
                'code' => $branches->get($row['branch_id'])->code,
                'name' => $branches->get($row['branch_id'])->name,
            ] : null,
            'advanced' => $row['advanced'],
            'deducted' => $row['deducted'],
            'balance' => $row['advanced'] - $row['deducted'],
        ], array_filter($balances, fn (array $row): bool => $row['advanced'] !== $row['deducted'])));

        return [
            'balances' => $rows,
            'advances' => EmployeeAdvance::query()
                ->with(self::ADVANCE_RELATIONS)
                ->where('subscriber_id', $subscriber->id)
                ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
                ->when($employeeId !== null, fn ($query) => $query->where('user_id', $employeeId))
                ->orderByDesc('advance_date')
                ->orderByDesc('id')
                ->get(),
        ];
    }

    /**
     * @param  array{branch_id: int, user_id: int, advance_date: string, amount: int, account: string, notes?: string|null}  $data
     */
    public function createAdvance(User $user, array $data): EmployeeAdvance
    {
        $subscriber = $this->subscriberOrFail($user);
        $branchId = (int) $data['branch_id'];
        $this->allowedBranchIds($user, $subscriber, $branchId);

        $employee = User::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('is_active', true)
            ->find((int) $data['user_id']);

        if ($employee === null) {
            throw ValidationException::withMessages([
                'user_id' => ['The selected employee is invalid.'],
            ]);
        }

        $date = $this->parseDate((string) $data['advance_date']);
        $this->assertNotFuture($date, 'advance_date');
        $this->assertPostable($subscriber->id, $date, 'advance_date');
        $account = TreasuryAccount::from((string) $data['account']);

        $advance = DB::transaction(function () use ($user, $subscriber, $branchId, $employee, $date, $account, $data): EmployeeAdvance {
            $advance = EmployeeAdvance::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => $branchId,
                'user_id' => $employee->id,
                'advance_date' => $date,
                'amount' => (int) $data['amount'],
                'account' => $account,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'created_by' => $user->id,
            ]);

            $this->autoJournalService->post(
                subscriberId: $subscriber->id,
                branchId: $branchId,
                date: $date,
                sourceType: AutoJournalService::SOURCE_EMPLOYEE_ADVANCE,
                sourceId: (int) $advance->id,
                notes: 'سلفة للموظف '.$employee->name,
                lines: [
                    ['account' => LedgerAccountRole::EmployeeAdvances, 'debit' => (int) $advance->amount, 'description' => 'سلفة '.$employee->name],
                    ['account' => $account, 'credit' => (int) $advance->amount, 'description' => 'صرف سلفة'],
                ],
                userId: $user->id,
            );

            return $advance;
        });

        return $advance->load(self::ADVANCE_RELATIONS);
    }

    public function voidAdvance(User $user, EmployeeAdvance $advance, string $reason): EmployeeAdvance
    {
        $subscriber = $this->subscriberOrFail($user);
        if ((int) $advance->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        $this->allowedBranchIds($user, $subscriber, (int) $advance->branch_id);

        if ($advance->isVoided()) {
            throw ValidationException::withMessages([
                'advance' => ['This advance is already voided.'],
            ]);
        }

        $this->assertPostable($subscriber->id, $advance->advance_date->toDateString(), 'advance');

        DB::transaction(function () use ($user, $subscriber, $advance, $reason): void {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();

            $row = $this->advanceBalances($subscriber->id, [(int) $advance->branch_id], (int) $advance->user_id)[0] ?? ['advanced' => 0, 'deducted' => 0];
            if ((int) $advance->amount > $row['advanced'] - $row['deducted']) {
                throw ValidationException::withMessages([
                    'advance' => ['This advance has already been deducted in a payroll.'],
                ]);
            }

            $advance->forceFill([
                'voided_at' => now(),
                'void_reason' => trim($reason),
                'voided_by' => $user->id,
            ])->save();

            $this->autoJournalService->reverse($subscriber->id, AutoJournalService::SOURCE_EMPLOYEE_ADVANCE, (int) $advance->id, $user->id, trim($reason));
        });

        return $advance->load(self::ADVANCE_RELATIONS);
    }

    /**
     * Salary goes on the employee's home branch; commission follows the branch of each invoice.
     *
     * @param  array{0: Carbon, 1: Carbon, 2: Carbon|null}  $commissionWindow
     * @param  list<array{user_id: int, salary?: int|null, advance_deduction?: int|null}>  $overrides
     * @return list<array<string, mixed>>
     */
    private function draftLines(int $subscriberId, int $branchId, array $commissionWindow, array $overrides): array
    {
        $commissions = $this->commissions($subscriberId, $branchId, $commissionWindow[0], $commissionWindow[1]);
        $advanceBalances = collect($this->advanceBalances($subscriberId, [$branchId], null))
            ->mapWithKeys(fn (array $row): array => [$row['user_id'] => $row['advanced'] - $row['deducted']]);

        $salaried = User::query()
            ->where('subscriber_id', $subscriberId)
            ->where('is_active', true)
            ->where('default_branch_id', $branchId)
            ->where('salary', '>', 0)
            ->pluck('id')
            ->all();

        $employeeIds = array_values(array_unique(array_merge(
            $salaried,
            array_keys($commissions),
            $advanceBalances->filter(fn (int $balance): bool => $balance > 0)->keys()->all(),
        )));

        $employees = User::query()->whereIn('id', $employeeIds)->get(['id', 'name', 'employee_no', 'salary', 'commission_rate', 'default_branch_id', 'is_active'])->keyBy('id');
        $overridesByUser = [];

        foreach ($overrides as $index => $override) {
            $userId = (int) $override['user_id'];
            if (! $employees->has($userId)) {
                throw ValidationException::withMessages([
                    'lines.'.$index.'.user_id' => ['The employee is not part of this payroll.'],
                ]);
            }
            $overridesByUser[$userId] = ['index' => $index, ...$override];
        }

        $lines = [];

        foreach ($employees->sortBy('name') as $employee) {
            $override = $overridesByUser[$employee->id] ?? [];
            $isHome = (int) $employee->default_branch_id === $branchId && $employee->is_active;
            $salary = array_key_exists('salary', $override) && $override['salary'] !== null
                ? (int) $override['salary']
                : ($isHome ? (int) $employee->salary : 0);
            $commission = $commissions[$employee->id] ?? 0;
            $earned = $salary + $commission;
            $advanceBalance = max(0, (int) $advanceBalances->get($employee->id, 0));

            if (array_key_exists('advance_deduction', $override) && $override['advance_deduction'] !== null) {
                $deduction = (int) $override['advance_deduction'];
                $field = 'lines.'.$override['index'].'.advance_deduction';

                if ($deduction > $advanceBalance) {
                    throw ValidationException::withMessages([
                        $field => ['The deduction exceeds the advance balance of '.$employee->name.'.'],
                    ]);
                }

                if ($deduction > max(0, $earned)) {
                    throw ValidationException::withMessages([
                        $field => ['The deduction exceeds the earnings of '.$employee->name.'.'],
                    ]);
                }
            } else {
                $deduction = min($advanceBalance, max(0, $earned));
            }

            $net = $earned - $deduction;
            if ($net < 0) {
                throw ValidationException::withMessages([
                    'lines' => ['The net pay of '.$employee->name.' cannot be negative.'],
                ]);
            }

            $lines[] = [
                'user_id' => (int) $employee->id,
                'name' => $employee->name,
                'employee_no' => $employee->employee_no,
                'commission_rate' => (float) ($employee->commission_rate ?? 0),
                'salary' => $salary,
                'commission' => $commission,
                'advance_balance' => $advanceBalance,
                'advance_deduction' => $deduction,
                'net' => $net,
            ];
        }

        return $lines;
    }

    /**
     * Net commission per salesperson on the branch's invoices of the month (credit notes deduct).
     *
     * @return array<int, int>
     */
    private function commissions(int $subscriberId, int $branchId, Carbon $from, Carbon $to): array
    {
        $credit = InvoiceType::Credit->value;

        return DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('branch_id', $branchId)
            ->whereNotNull('salesperson_id')
            ->whereIn('type', [InvoiceType::Sale->value, InvoiceType::Debit->value, $credit])
            ->whereBetween('issued_at', BusinessTime::between($from, $to))
            ->groupBy('salesperson_id')
            ->selectRaw('salesperson_id')
            ->selectRaw('SUM(CASE WHEN type = ? THEN 0 ELSE commission_amount END) as earned', [$credit])
            ->selectRaw('SUM(CASE WHEN type = ? THEN commission_amount ELSE 0 END) as returned', [$credit])
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->salesperson_id => (int) $row->earned - (int) $row->returned])
            ->filter(fn (int $commission): bool => $commission !== 0)
            ->all();
    }

    /**
     * Live advances versus deductions in non-cancelled payrolls, per employee and branch.
     *
     * @param  list<int>|null  $branchIds
     * @return list<array{user_id: int, branch_id: int, advanced: int, deducted: int}>
     */
    private function advanceBalances(int $subscriberId, ?array $branchIds, ?int $employeeId): array
    {
        $rows = [];

        DB::table('employee_advances')
            ->where('subscriber_id', $subscriberId)
            ->whereNull('voided_at')
            ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->when($employeeId !== null, fn ($query) => $query->where('user_id', $employeeId))
            ->groupBy('user_id', 'branch_id')
            ->selectRaw('user_id, branch_id, COALESCE(SUM(amount), 0) as amount')
            ->get()
            ->each(function (object $row) use (&$rows): void {
                $key = $row->user_id.'-'.$row->branch_id;
                $rows[$key] = ['user_id' => (int) $row->user_id, 'branch_id' => (int) $row->branch_id, 'advanced' => (int) $row->amount, 'deducted' => 0];
            });

        DB::table('payroll_lines as pl')
            ->join('payroll_runs as pr', 'pr.id', '=', 'pl.payroll_run_id')
            ->where('pr.subscriber_id', $subscriberId)
            ->whereNull('pr.cancelled_at')
            ->where('pl.advance_deduction', '>', 0)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('pr.branch_id', $branchIds))
            ->when($employeeId !== null, fn ($query) => $query->where('pl.user_id', $employeeId))
            ->groupBy('pl.user_id', 'pr.branch_id')
            ->selectRaw('pl.user_id, pr.branch_id, COALESCE(SUM(pl.advance_deduction), 0) as amount')
            ->get()
            ->each(function (object $row) use (&$rows): void {
                $key = $row->user_id.'-'.$row->branch_id;
                $rows[$key] ??= ['user_id' => (int) $row->user_id, 'branch_id' => (int) $row->branch_id, 'advanced' => 0, 'deducted' => 0];
                $rows[$key]['deducted'] += (int) $row->amount;
            });

        return array_values($rows);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{salary: int, commission: int, advance_deduction: int, net: int}
     */
    private function totals(array $lines): array
    {
        return [
            'salary' => (int) array_sum(array_column($lines, 'salary')),
            'commission' => (int) array_sum(array_column($lines, 'commission')),
            'advance_deduction' => (int) array_sum(array_column($lines, 'advance_deduction')),
            'net' => (int) array_sum(array_column($lines, 'net')),
        ];
    }

    /**
     * Commissions start right after the previous month's early cut-off (if it was recorded before month end)
     * and stop now when this month is recorded early; the third value is that early cut-off.
     *
     * @return array{0: Carbon, 1: Carbon, 2: Carbon|null}
     */
    private function commissionWindow(int $subscriberId, int $branchId, Carbon $from, Carbon $to): array
    {
        $previousCutoff = PayrollRun::query()
            ->where('subscriber_id', $subscriberId)
            ->where('branch_id', $branchId)
            ->where('month', $from->copy()->subMonthNoOverflow()->format('Y-m'))
            ->whereNull('cancelled_at')
            ->whereNotNull('commission_through')
            ->first()
            ?->commission_through;

        $cutoff = $this->isRecordedEarly($to) ? now()->startOfSecond() : null;

        return [
            $previousCutoff !== null ? $previousCutoff->copy()->addSecond() : $from,
            $cutoff ?? $to,
            $cutoff,
        ];
    }

    private function isRecordedEarly(Carbon $to): bool
    {
        return $to->toDateString() >= Carbon::now(self::TIMEZONE)->toDateString();
    }

    private function assertCanRecord(int $subscriberId, int $branchId, string $month, Carbon $to): void
    {
        if ($this->isRecordedEarly($to)) {
            $today = Carbon::now(self::TIMEZONE);

            if ($month !== $today->format('Y-m')) {
                throw ValidationException::withMessages([
                    'month' => ['The payroll month has not ended yet.'],
                ]);
            }

            if ($today->day < self::EARLY_RECORD_DAY) {
                throw ValidationException::withMessages([
                    'month' => ['Payroll for the current month can be recorded from day '.self::EARLY_RECORD_DAY.'.'],
                ]);
            }
        }

        $exists = PayrollRun::query()
            ->where('subscriber_id', $subscriberId)
            ->where('branch_id', $branchId)
            ->where('month', $month)
            ->whereNull('cancelled_at')
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'month' => ['Payroll for '.$month.' is already recorded for this branch.'],
            ]);
        }

        $this->assertPostable($subscriberId, $this->accrualDateFor($to), 'month');
    }

    /**
     * Payroll recorded before month end is accrued today, so its payment never precedes the liability.
     */
    private function accrualDateFor(Carbon $to): string
    {
        return $this->isRecordedEarly($to)
            ? Carbon::now(self::TIMEZONE)->toDateString()
            : $to->toDateString();
    }

    /**
     * The next payroll already includes the commissions earned after this run's early cut-off, so recording
     * this month again would pay them twice.
     */
    private function assertCommissionsNotCarried(PayrollRun $run): void
    {
        if ($run->commission_through === null) {
            return;
        }

        $nextMonth = $run->period_from->copy()->addMonthNoOverflow()->format('Y-m');
        $isCarried = PayrollRun::query()
            ->where('subscriber_id', $run->subscriber_id)
            ->where('branch_id', $run->branch_id)
            ->where('month', $nextMonth)
            ->whereNull('cancelled_at')
            ->exists();

        if ($isCarried) {
            throw ValidationException::withMessages([
                'payroll' => ['Cancel the payroll of '.$nextMonth.' first; it includes commissions carried over from this month.'],
            ]);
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

    private function assertNotFuture(string $date, string $field): void
    {
        if ($date > Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                $field => ['The date cannot be in the future.'],
            ]);
        }
    }

    private function assertPostable(int $subscriberId, string $date, string $field): void
    {
        $lockedUntil = AccountingPeriodLock::query()->where('subscriber_id', $subscriberId)->value('locked_until');
        if ($lockedUntil !== null && $date <= Carbon::parse($lockedUntil)->toDateString()) {
            throw ValidationException::withMessages([
                $field => ['Accounting period is locked until '.Carbon::parse($lockedUntil)->toDateString().'.'],
            ]);
        }

        $this->fiscalYearGuard->assertOpen($subscriberId, $date, $field);
    }

    /**
     * @return list<int>|null
     */
    private function allowedBranchIds(User $user, Subscriber $subscriber, mixed $branchId): ?array
    {
        if (! filled($branchId)) {
            return $user->scopedBranchIds(null);
        }

        $branchId = (int) $branchId;

        if (! Branch::query()->where('subscriber_id', $subscriber->id)->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => ['The selected branch is invalid.'],
            ]);
        }

        if (! $user->canSeeBranch($branchId)) {
            throw ValidationException::withMessages([
                'branch_id' => ['You do not have access to this branch.'],
            ]);
        }

        return [$branchId];
    }

    private function assertOwnsRun(Subscriber $subscriber, PayrollRun $run): void
    {
        if ((int) $run->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
    }

    private function parseDate(string $value): string
    {
        return Carbon::parse($value, self::TIMEZONE)->toDateString();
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
