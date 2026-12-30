<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\VatReturn;
use App\Models\Subscriber\VatReturnLine;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes output and input VAT into one payable balance per branch, then records the payment.
 */
class VatReturnService
{
    private const TIMEZONE = 'Asia/Riyadh';

    private const RELATIONS = ['lines.branch', 'closer', 'payer', 'canceller'];

    public function __construct(
        private AutoJournalService $autoJournalService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    /**
     * @return array{returns: Collection<int, VatReturn>, closed_through: string|null, next_period_from: string|null}
     */
    public function index(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $closedThrough = $this->closedThrough($subscriber->id);

        return [
            'returns' => VatReturn::query()
                ->with(self::RELATIONS)
                ->where('subscriber_id', $subscriber->id)
                ->orderByDesc('period_to')
                ->orderByDesc('id')
                ->get(),
            'closed_through' => $closedThrough,
            'next_period_from' => $closedThrough !== null
                ? Carbon::parse($closedThrough)->addDay()->toDateString()
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(User $user, string $periodTo): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $periodTo = $this->parseDate($periodTo);
        $this->assertClosable($subscriber->id, $periodTo);

        $balances = $this->branchBalances($subscriber->id, $periodTo);
        $branches = Branch::withTrashed()->where('subscriber_id', $subscriber->id)->get(['id', 'code', 'name'])->keyBy('id');

        $rows = [];
        foreach ($balances as $branchId => $balance) {
            $branch = $branches->get($branchId);
            $rows[] = [
                'branch_id' => $branchId,
                'code' => $branch?->code,
                'name' => $branch?->name,
                'output_vat' => $balance['output_vat'],
                'input_vat' => $balance['input_vat'],
                'net_vat' => $balance['output_vat'] - $balance['input_vat'],
            ];
        }

        return [
            'period_from' => $this->periodFrom($subscriber->id, $periodTo),
            'period_to' => $periodTo,
            'branches' => $rows,
            'output_vat' => array_sum(array_column($rows, 'output_vat')),
            'input_vat' => array_sum(array_column($rows, 'input_vat')),
            'net_vat' => array_sum(array_column($rows, 'net_vat')),
        ];
    }

    public function close(User $user, string $periodTo): VatReturn
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertAllBranches($user);
        $periodTo = $this->parseDate($periodTo);

        $vatReturn = DB::transaction(function () use ($subscriber, $user, $periodTo): VatReturn {
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();
            $this->assertClosable($subscriber->id, $periodTo);

            $balances = $this->branchBalances($subscriber->id, $periodTo);

            if ($balances === []) {
                throw ValidationException::withMessages([
                    'period_to' => ['There is no VAT balance to close.'],
                ]);
            }

            $output = array_sum(array_column($balances, 'output_vat'));
            $input = array_sum(array_column($balances, 'input_vat'));

            $vatReturn = VatReturn::query()->create([
                'subscriber_id' => $subscriber->id,
                'period_from' => $this->periodFrom($subscriber->id, $periodTo),
                'period_to' => $periodTo,
                'output_vat' => $output,
                'input_vat' => $input,
                'net_vat' => $output - $input,
                'closed_by' => $user->id,
                'closed_at' => now(),
            ]);

            $payableId = $this->autoJournalService->accountFor($subscriber->id, LedgerAccountRole::VatPayable);

            foreach ($balances as $branchId => $balance) {
                $net = $balance['output_vat'] - $balance['input_vat'];

                VatReturnLine::query()->create([
                    'vat_return_id' => $vatReturn->id,
                    'branch_id' => $branchId,
                    'output_vat' => $balance['output_vat'],
                    'input_vat' => $balance['input_vat'],
                    'net_vat' => $net,
                ]);

                $lines = [];
                foreach ($balance['accounts'] as $accountId => $debitMinusCredit) {
                    $lines[] = ['account' => $accountId, 'credit' => $debitMinusCredit, 'description' => 'إقفال رصيد الضريبة'];
                }
                $lines[] = ['account' => $payableId, 'credit' => $net, 'description' => 'صافي الضريبة المستحقة'];

                $this->autoJournalService->record(
                    subscriberId: $subscriber->id,
                    branchId: $branchId,
                    date: $periodTo,
                    sourceType: AutoJournalService::SOURCE_VAT_CLOSING,
                    sourceId: $vatReturn->id,
                    notes: 'إقفال ضريبة القيمة المضافة حتى '.$periodTo,
                    lines: $lines,
                    userId: $user->id,
                );
            }

            return $vatReturn;
        });

        return $vatReturn->load(self::RELATIONS);
    }

    /**
     * @param  array{account: string, paid_at: string, reference?: string|null}  $data
     */
    public function pay(User $user, VatReturn $vatReturn, array $data): VatReturn
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsReturn($subscriber, $vatReturn);
        $this->assertAllBranches($user);

        if ($vatReturn->status() !== 'closed') {
            throw ValidationException::withMessages([
                'vat_return' => ['Only a closed, unpaid VAT return can be paid.'],
            ]);
        }

        if ($vatReturn->net_vat <= 0) {
            throw ValidationException::withMessages([
                'vat_return' => ['There is no VAT payable on this return.'],
            ]);
        }

        $paidAt = $this->parseDate($data['paid_at']);
        if ($paidAt < $vatReturn->period_to->toDateString()) {
            throw ValidationException::withMessages([
                'paid_at' => ['The payment date must be on or after the end of the VAT period.'],
            ]);
        }
        if ($paidAt > Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                'paid_at' => ['The date cannot be in the future.'],
            ]);
        }
        $this->assertPostable($subscriber->id, $paidAt, 'paid_at');

        $account = TreasuryAccount::from($data['account']);

        DB::transaction(function () use ($subscriber, $user, $vatReturn, $paidAt, $account, $data): void {
            foreach ($vatReturn->lines()->get() as $line) {
                $this->autoJournalService->record(
                    subscriberId: $subscriber->id,
                    branchId: (int) $line->branch_id,
                    date: $paidAt,
                    sourceType: AutoJournalService::SOURCE_VAT_PAYMENT,
                    sourceId: $vatReturn->id,
                    notes: 'سداد ضريبة القيمة المضافة حتى '.$vatReturn->period_to->toDateString(),
                    lines: [
                        ['account' => LedgerAccountRole::VatPayable, 'debit' => $line->net_vat, 'description' => 'سداد الضريبة المستحقة'],
                        ['account' => $account, 'credit' => $line->net_vat, 'description' => $data['reference'] ?? null],
                    ],
                    userId: $user->id,
                );
            }

            $vatReturn->update([
                'paid_at' => $paidAt,
                'payment_account' => $account,
                'payment_reference' => $data['reference'] ?? null,
                'paid_by' => $user->id,
            ]);
        });

        return $vatReturn->refresh()->load(self::RELATIONS);
    }

    public function cancel(User $user, VatReturn $vatReturn, ?string $reason): VatReturn
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsReturn($subscriber, $vatReturn);
        $this->assertAllBranches($user);

        if ($vatReturn->status() === 'cancelled') {
            throw ValidationException::withMessages([
                'vat_return' => ['This VAT return is already cancelled.'],
            ]);
        }

        $latestId = VatReturn::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereNull('cancelled_at')
            ->orderByDesc('period_to')
            ->orderByDesc('id')
            ->value('id');

        if ((int) $latestId !== $vatReturn->id) {
            throw ValidationException::withMessages([
                'vat_return' => ['Only the latest VAT return can be cancelled.'],
            ]);
        }

        $this->assertPostable($subscriber->id, $vatReturn->period_to->toDateString(), 'vat_return');
        if ($vatReturn->paid_at !== null) {
            $this->assertPostable($subscriber->id, $vatReturn->paid_at->toDateString(), 'vat_return');
        }

        DB::transaction(function () use ($subscriber, $user, $vatReturn, $reason): void {
            JournalEntry::query()
                ->where('subscriber_id', $subscriber->id)
                ->whereIn('source_type', [AutoJournalService::SOURCE_VAT_CLOSING, AutoJournalService::SOURCE_VAT_PAYMENT])
                ->where('source_id', $vatReturn->id)
                ->whereNull('voided_at')
                ->update([
                    'voided_at' => now(),
                    'void_reason' => trim('إلغاء إقفال الضريبة'.($reason !== null && $reason !== '' ? ' - '.$reason : '')),
                ]);

            $vatReturn->update([
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancel_reason' => $reason,
            ]);
        });

        return $vatReturn->refresh()->load(self::RELATIONS);
    }

    /**
     * Cumulative VAT account balances up to the period end, per branch and account.
     *
     * @return array<int, array{output_vat: int, input_vat: int, accounts: array<int, int>}>
     */
    private function branchBalances(int $subscriberId, string $periodTo): array
    {
        $this->autoJournalService->ensureSystemAccounts($subscriberId);

        $accountRoles = LedgerAccount::query()
            ->where('subscriber_id', $subscriberId)
            ->whereIn('role', [LedgerAccountRole::VatOutput->value, LedgerAccountRole::VatInput->value])
            ->pluck('role', 'id');

        if ($accountRoles->isEmpty()) {
            return [];
        }

        $rows = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.subscriber_id', $subscriberId)
            ->whereNull('je.voided_at')
            ->whereDate('je.entry_date', '<=', $periodTo)
            ->whereIn('jl.account_id', $accountRoles->keys()->all())
            ->groupBy('je.branch_id', 'jl.account_id')
            ->orderBy('je.branch_id')
            ->selectRaw('je.branch_id, jl.account_id, COALESCE(SUM(jl.debit), 0) as debit, COALESCE(SUM(jl.credit), 0) as credit')
            ->get();

        $balances = [];
        foreach ($rows as $row) {
            $debitMinusCredit = (int) $row->debit - (int) $row->credit;
            if ($debitMinusCredit === 0) {
                continue;
            }

            $branchId = (int) $row->branch_id;
            $balances[$branchId] ??= ['output_vat' => 0, 'input_vat' => 0, 'accounts' => []];
            $balances[$branchId]['accounts'][(int) $row->account_id] = $debitMinusCredit;

            if ($accountRoles->get((int) $row->account_id) === LedgerAccountRole::VatOutput) {
                $balances[$branchId]['output_vat'] -= $debitMinusCredit;
            } else {
                $balances[$branchId]['input_vat'] += $debitMinusCredit;
            }
        }

        return $balances;
    }

    /**
     * The last day must be over: anything posted later that day would fall into the next return.
     */
    private function assertClosable(int $subscriberId, string $periodTo): void
    {
        if ($periodTo >= Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                'period_to' => ['The VAT period has not ended yet.'],
            ]);
        }

        $closedThrough = $this->closedThrough($subscriberId);
        if ($closedThrough !== null && $periodTo <= $closedThrough) {
            throw ValidationException::withMessages([
                'period_to' => ['VAT is already closed through '.$closedThrough.'.'],
            ]);
        }

        $this->assertPostable($subscriberId, $periodTo, 'period_to');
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

    private function closedThrough(int $subscriberId): ?string
    {
        $date = VatReturn::query()
            ->where('subscriber_id', $subscriberId)
            ->whereNull('cancelled_at')
            ->max('period_to');

        return $date !== null ? Carbon::parse($date)->toDateString() : null;
    }

    private function periodFrom(int $subscriberId, string $periodTo): string
    {
        $closedThrough = $this->closedThrough($subscriberId);

        if ($closedThrough !== null) {
            return Carbon::parse($closedThrough)->addDay()->toDateString();
        }

        $earliest = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('ledger_accounts as la', 'la.id', '=', 'jl.account_id')
            ->where('je.subscriber_id', $subscriberId)
            ->whereNull('je.voided_at')
            ->whereIn('la.role', [LedgerAccountRole::VatOutput->value, LedgerAccountRole::VatInput->value])
            ->whereDate('je.entry_date', '<=', $periodTo)
            ->min('je.entry_date');

        return Carbon::parse($earliest ?? Carbon::parse($periodTo)->startOfMonth())->toDateString();
    }

    private function assertAllBranches(User $user): void
    {
        if (! $user->hasAllBranchAccess()) {
            abort(403, 'VAT closing requires access to all branches.');
        }
    }

    private function assertOwnsReturn(Subscriber $subscriber, VatReturn $vatReturn): void
    {
        if ((int) $vatReturn->subscriber_id !== (int) $subscriber->id) {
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
