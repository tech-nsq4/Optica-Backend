<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\BnplProvider;
use App\Enums\Subscriber\ExpensePaymentMethod;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\SupplierPaymentMethod;
use App\Enums\Subscriber\TreasuryAccount;
use App\Enums\Subscriber\TreasuryEntryKind;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\CardSettlement;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\ProviderSettlement;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\TreasuryEntry;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TreasuryService
{
    private const TIMEZONE = 'Asia/Riyadh';

    public function __construct(
        private JournalPostingService $journalPostingService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    /**
     * @param  array{branch_id?: int|null, from?: string|null, to?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function summary(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);
        [$from, $to] = $this->resolveDateRange($filters);
        $branchIds = $user->scopedBranchIds(filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null);

        $cash = $this->accountBucket($subscriber->id, $branchIds, 'cash', $from, $to);
        $bank = $this->accountBucket($subscriber->id, $branchIds, 'bank', $from, $to);
        $cards = $this->accountBucket($subscriber->id, $branchIds, 'cards', $from, $to);
        $providers = $this->accountBucket($subscriber->id, $branchIds, 'providers', $from, $to);

        $insurerReceipts = $this->insurerReceipts($subscriber->id, $branchIds, $from, $to);

        $entries = TreasuryEntry::query()
            ->with('branch')
            ->where('subscriber_id', $subscriber->id)
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get();

        $settlements = ProviderSettlement::query()
            ->with('branch')
            ->where('subscriber_id', $subscriber->id)
            ->whereDate('settle_date', '>=', $from)
            ->whereDate('settle_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->orderByDesc('settle_date')
            ->orderByDesc('id')
            ->get();

        $cardSettlements = CardSettlement::query()
            ->with('branch')
            ->where('subscriber_id', $subscriber->id)
            ->whereDate('settle_date', '>=', $from)
            ->whereDate('settle_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->orderByDesc('settle_date')
            ->orderByDesc('id')
            ->get();

        $totalNet = $cash['net'] + $bank['net'];
        $openingTotal = $cash['opening'] + $bank['opening'];
        $closingTotal = $cash['closing'] + $bank['closing'];

        return [
            'cash' => $cash,
            'bank' => $bank,
            'cards' => $cards,
            'providers' => $providers,
            'insurer_receipts' => $insurerReceipts,
            'total_net' => $totalNet,
            'opening_total' => $openingTotal,
            'closing_total' => $closingTotal,
            'entries' => $entries,
            'provider_settlements' => $settlements,
            'provider_balances' => $this->providerBalanceRows($subscriber, $branchIds),
            'card_settlements' => $cardSettlements,
            'locked_until' => $this->lockedUntil($subscriber) ?? '',
        ];
    }

    /**
     * @param  array{
     *     branch_id: int,
     *     entry_date: string,
     *     kind: string,
     *     account: string,
     *     target_account?: string|null,
     *     amount: int,
     *     description?: string|null,
     *     reference?: string|null
     * }  $data
     */
    public function createEntry(User $user, array $data): TreasuryEntry
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertBranchOwned($subscriber, (int) $data['branch_id']);
        $this->assertNotLocked($subscriber, (string) $data['entry_date']);

        $kind = TreasuryEntryKind::from((string) $data['kind']);
        $account = TreasuryAccount::from((string) $data['account']);
        $target = null;

        if ($kind === TreasuryEntryKind::Transfer) {
            $targetValue = (string) ($data['target_account'] ?? '');
            if ($targetValue === '') {
                throw ValidationException::withMessages([
                    'target_account' => ['The target account is required for transfers.'],
                ]);
            }
            $target = TreasuryAccount::from($targetValue);
            if ($target === $account) {
                throw ValidationException::withMessages([
                    'target_account' => ['The target account must differ from the source account.'],
                ]);
            }
        }

        $counterAccountId = $kind === TreasuryEntryKind::Transfer
            ? null
            : $this->resolveCounterAccountId($subscriber, $data['counter_account_id'] ?? null);

        $entry = DB::transaction(function () use ($user, $subscriber, $data, $kind, $account, $target, $counterAccountId): TreasuryEntry {
            $entry = TreasuryEntry::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => (int) $data['branch_id'],
                'entry_date' => $data['entry_date'],
                'kind' => $kind,
                'account' => $account,
                'target_account' => $target,
                'counter_account_id' => $counterAccountId,
                'amount' => (int) $data['amount'],
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'created_by' => $user->id,
            ]);

            $this->journalPostingService->postTreasuryEntry($entry, $user->id);

            return $entry;
        });

        return $entry->loadMissing(['branch', 'counterAccount']);
    }

    /**
     * @param  array{
     *     branch_id?: int,
     *     entry_date?: string,
     *     kind?: string,
     *     account?: string,
     *     target_account?: string|null,
     *     amount?: int,
     *     description?: string|null,
     *     reference?: string|null
     * }  $data
     */
    public function updateEntry(User $user, TreasuryEntry $entry, array $data): TreasuryEntry
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsEntry($user, $entry);
        $this->assertNotLocked($subscriber, $entry->entry_date?->toDateString() ?? '');

        if (array_key_exists('branch_id', $data)) {
            $this->assertBranchOwned($subscriber, (int) $data['branch_id']);
            $entry->branch_id = (int) $data['branch_id'];
        }

        if (array_key_exists('entry_date', $data)) {
            $this->assertNotLocked($subscriber, (string) $data['entry_date']);
            $entry->entry_date = $data['entry_date'];
        }

        $kind = array_key_exists('kind', $data)
            ? TreasuryEntryKind::from((string) $data['kind'])
            : $entry->kind;
        $account = array_key_exists('account', $data)
            ? TreasuryAccount::from((string) $data['account'])
            : $entry->account;

        $entry->kind = $kind;
        $entry->account = $account;

        if ($kind === TreasuryEntryKind::Transfer) {
            $targetValue = array_key_exists('target_account', $data)
                ? (string) ($data['target_account'] ?? '')
                : ($entry->target_account?->value ?? '');
            if ($targetValue === '') {
                throw ValidationException::withMessages([
                    'target_account' => ['The target account is required for transfers.'],
                ]);
            }
            $target = TreasuryAccount::from($targetValue);
            if ($target === $account) {
                throw ValidationException::withMessages([
                    'target_account' => ['The target account must differ from the source account.'],
                ]);
            }
            $entry->target_account = $target;
            $entry->counter_account_id = null;
        } else {
            $entry->target_account = null;

            if (array_key_exists('counter_account_id', $data)) {
                $entry->counter_account_id = $this->resolveCounterAccountId($subscriber, $data['counter_account_id']);
            }
        }

        if (array_key_exists('amount', $data)) {
            $entry->amount = (int) $data['amount'];
        }
        if (array_key_exists('description', $data)) {
            $entry->description = filled($data['description']) ? trim((string) $data['description']) : null;
        }
        if (array_key_exists('reference', $data)) {
            $entry->reference = filled($data['reference']) ? trim((string) $data['reference']) : null;
        }

        $repost = $entry->isDirty(['branch_id', 'entry_date', 'kind', 'account', 'target_account', 'counter_account_id', 'amount']);

        DB::transaction(function () use ($user, $entry, $repost): void {
            $entry->save();

            if ($repost) {
                $this->journalPostingService->reverse((int) $entry->subscriber_id, AutoJournalService::SOURCE_TREASURY_ENTRY, (int) $entry->id, $user->id, 'تعديل السند');
                $this->journalPostingService->postTreasuryEntry($entry, $user->id);
            }
        });

        return $entry->loadMissing(['branch', 'counterAccount']);
    }

    public function deleteEntry(User $user, TreasuryEntry $entry): void
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsEntry($user, $entry);
        $this->assertNotLocked($subscriber, $entry->entry_date?->toDateString() ?? '');

        DB::transaction(function () use ($user, $entry): void {
            $this->journalPostingService->reverse((int) $entry->subscriber_id, AutoJournalService::SOURCE_TREASURY_ENTRY, (int) $entry->id, $user->id, 'حذف السند');
            $entry->delete();
        });
    }

    /**
     * @param  array{
     *     branch_id: int,
     *     provider: string,
     *     settle_date: string,
     *     gross: int,
     *     fee?: int|null,
     *     fee_tax?: int|null,
     *     reference?: string|null
     * }  $data
     */
    public function createSettlement(User $user, array $data): ProviderSettlement
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertBranchOwned($subscriber, (int) $data['branch_id']);
        $this->assertBranchVisible($user, (int) $data['branch_id']);
        $settleDate = Carbon::parse((string) $data['settle_date'], self::TIMEZONE)->toDateString();
        $this->assertNotLocked($subscriber, $settleDate);

        if ($settleDate > Carbon::now(self::TIMEZONE)->toDateString()) {
            throw ValidationException::withMessages([
                'settle_date' => ['The settlement date cannot be in the future.'],
            ]);
        }

        $provider = BnplProvider::tryFromLabel((string) $data['provider']);
        if ($provider === null) {
            throw ValidationException::withMessages([
                'provider' => ['The selected provider is invalid.'],
            ]);
        }

        $gross = (int) $data['gross'];
        $fee = (int) ($data['fee'] ?? 0);
        $feeTax = (int) ($data['fee_tax'] ?? 0);

        if ($fee + $feeTax > $gross) {
            throw ValidationException::withMessages([
                'fee' => ['Fee and fee tax cannot exceed the gross amount.'],
            ]);
        }

        $settlement = DB::transaction(function () use ($user, $subscriber, $data, $provider, $settleDate, $gross, $fee, $feeTax): ProviderSettlement {
            // Serializes settlements of the shop, so two of them cannot clear the same sales.
            Subscriber::query()->whereKey($subscriber->id)->lockForUpdate()->first();

            $branchId = (int) $data['branch_id'];
            $available = $this->providerBalances($subscriber->id, [$branchId], $settleDate)[$branchId][$provider->value] ?? 0;
            if ($gross > $available) {
                throw ValidationException::withMessages([
                    'gross' => ['The settlement exceeds the branch '.$provider->value.' balance of '.number_format(max(0, $available) / 100, 2, '.', '').' SAR.'],
                ]);
            }

            $settlement = ProviderSettlement::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => (int) $data['branch_id'],
                'provider' => $provider,
                'settle_date' => $settleDate,
                'gross' => $gross,
                'fee' => $fee,
                'fee_tax' => $feeTax,
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'created_by' => $user->id,
            ]);

            $this->journalPostingService->postProviderSettlement($settlement, $user->id);

            return $settlement;
        });

        return $settlement->loadMissing('branch');
    }

    public function voidSettlement(User $user, ProviderSettlement $settlement, string $reason): ProviderSettlement
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsSettlement($user, $settlement);
        $this->assertBranchVisible($user, (int) $settlement->branch_id);
        $this->assertNotLocked($subscriber, $settlement->settle_date?->toDateString() ?? '');

        if ($settlement->isVoided()) {
            throw ValidationException::withMessages([
                'settlement' => ['This settlement is already voided.'],
            ]);
        }

        DB::transaction(function () use ($user, $settlement, $reason): void {
            $settlement->forceFill([
                'voided_at' => now(),
                'void_reason' => trim($reason),
            ])->save();

            $this->journalPostingService->reverse((int) $settlement->subscriber_id, AutoJournalService::SOURCE_PROVIDER_SETTLEMENT, (int) $settlement->id, $user->id, trim($reason));
        });

        return $settlement->loadMissing('branch');
    }

    /**
     * @param  array{date: string}  $data
     */
    public function lockPeriod(User $user, array $data): AccountingPeriodLock
    {
        $subscriber = $this->subscriberOrFail($user);
        $date = Carbon::parse((string) $data['date'], self::TIMEZONE)->toDateString();
        $currentLock = $this->lockedUntil($subscriber);

        if ($currentLock !== null && $date < $currentLock && ! $user->isOwner()) {
            throw ValidationException::withMessages([
                'date' => ['Only the account owner can reopen a locked period.'],
            ]);
        }

        $lock = AccountingPeriodLock::query()->updateOrCreate(
            ['subscriber_id' => $subscriber->id],
            [
                'locked_until' => $date,
                'locked_by' => $user->id,
            ],
        );

        return $lock;
    }

    /**
     * @return array{in: int, out: int, net: int, opening: int, closing: int}
     */
    private function accountBucket(int $subscriberId, ?array $branchIds, string $bucket, string $from, string $to): array
    {
        $before = $this->movements($subscriberId, $branchIds, $bucket, null, Carbon::parse($from, self::TIMEZONE)->subDay()->toDateString());
        $period = $this->movements($subscriberId, $branchIds, $bucket, $from, $to);

        $opening = $before['in'] - $before['out'];
        $net = $period['in'] - $period['out'];

        return [
            'in' => $period['in'],
            'out' => $period['out'],
            'net' => $net,
            'opening' => $opening,
            'closing' => $opening + $net,
        ];
    }

    /**
     * @return array{in: int, out: int}
     */
    private function movements(int $subscriberId, ?array $branchIds, string $bucket, ?string $from, ?string $to): array
    {
        $in = 0;
        $out = 0;

        // POS / invoice payments (sales = in, credit refunds = out)
        $paymentRows = DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->where('p.subscriber_id', $subscriberId)
            ->where('p.status', PaymentStatus::Captured->value)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->when($from !== null, fn ($q) => $q->where('p.created_at', '>=', BusinessTime::dayStart($from)))
            ->when($to !== null, fn ($q) => $q->where('p.created_at', '<=', BusinessTime::dayEnd($to)))
            ->select('p.method', 'p.amount', 'i.type')
            ->get();

        foreach ($paymentRows as $row) {
            $mapped = $this->mapPaymentMethodToBucket((string) $row->method);
            if ($mapped !== $bucket) {
                continue;
            }
            $amount = (int) $row->amount;
            if ($row->type === InvoiceType::Sale->value) {
                $in += $amount;
            } elseif ($row->type === InvoiceType::Credit->value) {
                $out += $amount;
            }
        }

        // Supplier payments (out)
        if (in_array($bucket, ['cash', 'bank'], true)) {
            $supplierMethod = $bucket === 'cash'
                ? SupplierPaymentMethod::Cash->value
                : SupplierPaymentMethod::Transfer->value;

            $supplierOut = (int) DB::table('supplier_payments as sp')
                ->join('purchase_invoices as pi', 'pi.id', '=', 'sp.purchase_invoice_id')
                ->where('sp.subscriber_id', $subscriberId)
                ->where('sp.method', $supplierMethod)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('pi.branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->where('sp.paid_at', '>=', BusinessTime::dayStart($from)))
                ->when($to !== null, fn ($q) => $q->where('sp.paid_at', '<=', BusinessTime::dayEnd($to)))
                ->sum('sp.amount');
            $out += $supplierOut;

            $supplierRefunds = (int) DB::table('purchase_returns')
                ->where('subscriber_id', $subscriberId)
                ->where('refund_method', $supplierMethod)
                ->where('refund_amount', '>', 0)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('return_date', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('return_date', '<=', $to))
                ->sum('refund_amount');
            $in += $supplierRefunds;
        }

        // Operating expenses (out)
        if (in_array($bucket, ['cash', 'bank', 'cards'], true)) {
            $expenseMethods = match ($bucket) {
                'cash' => [ExpensePaymentMethod::Cash->value],
                'bank' => [ExpensePaymentMethod::Transfer->value, ExpensePaymentMethod::Card->value],
                'cards' => [],
                default => [],
            };

            if ($expenseMethods !== []) {
                $expenseOut = (int) DB::table('expenses')
                    ->where('subscriber_id', $subscriberId)
                    ->whereIn('method', $expenseMethods)
                    ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                    ->when($from !== null, fn ($q) => $q->whereDate('expense_date', '>=', $from))
                    ->when($to !== null, fn ($q) => $q->whereDate('expense_date', '<=', $to))
                    ->sum('total');
                $out += $expenseOut;
            }
        }

        // Manual treasury vouchers
        if (in_array($bucket, ['cash', 'bank'], true)) {
            $entries = DB::table('treasury_entries')
                ->where('subscriber_id', $subscriberId)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('entry_date', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('entry_date', '<=', $to))
                ->get(['kind', 'account', 'target_account', 'amount']);

            foreach ($entries as $entry) {
                $amount = (int) $entry->amount;
                if ($entry->kind === TreasuryEntryKind::In->value && $entry->account === $bucket) {
                    $in += $amount;
                } elseif ($entry->kind === TreasuryEntryKind::Out->value && $entry->account === $bucket) {
                    $out += $amount;
                } elseif ($entry->kind === TreasuryEntryKind::Transfer->value) {
                    if ($entry->account === $bucket) {
                        $out += $amount;
                    }
                    if ($entry->target_account === $bucket) {
                        $in += $amount;
                    }
                }
            }
        }

        // Provider settlements: clear providers → bank (net of fees)
        if ($bucket === 'providers' || $bucket === 'bank') {
            $settlements = DB::table('provider_settlements')
                ->where('subscriber_id', $subscriberId)
                ->whereNull('voided_at')
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('settle_date', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('settle_date', '<=', $to))
                ->get(['gross', 'fee', 'fee_tax']);

            foreach ($settlements as $settlement) {
                $gross = (int) $settlement->gross;
                $net = max(0, $gross - (int) $settlement->fee - (int) $settlement->fee_tax);
                if ($bucket === 'providers') {
                    $out += $gross;
                }
                if ($bucket === 'bank') {
                    $in += $net;
                }
            }
        }

        // Card settlements: clear mada/card sales → bank (net of fees)
        if ($bucket === 'cards' || $bucket === 'bank') {
            $cardSettlements = DB::table('card_settlements')
                ->where('subscriber_id', $subscriberId)
                ->whereNull('voided_at')
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('settle_date', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('settle_date', '<=', $to))
                ->get(['gross', 'fee', 'fee_tax']);

            foreach ($cardSettlements as $settlement) {
                $gross = (int) $settlement->gross;
                if ($bucket === 'cards') {
                    $out += $gross;
                } else {
                    $in += $gross - (int) $settlement->fee - (int) $settlement->fee_tax;
                }
            }
        }

        // Captured insurance payments / paid claims → bank + insurer_receipts tracked separately
        if ($bucket === 'bank') {
            $in += $this->insurerReceipts($subscriberId, $branchIds, $from, $to);
        }

        // VAT payments (out; a branch carrying a VAT credit receives its share back)
        if (in_array($bucket, ['cash', 'bank'], true)) {
            $vatPaid = (int) DB::table('vat_return_lines as vl')
                ->join('vat_returns as vr', 'vr.id', '=', 'vl.vat_return_id')
                ->where('vr.subscriber_id', $subscriberId)
                ->whereNull('vr.cancelled_at')
                ->where('vr.payment_account', $bucket)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('vl.branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('vr.paid_at', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('vr.paid_at', '<=', $to))
                ->sum('vl.net_vat');

            if ($vatPaid >= 0) {
                $out += $vatPaid;
            } else {
                $in += -$vatPaid;
            }
        }

        // Employee advances and payroll payments (out)
        if (in_array($bucket, ['cash', 'bank'], true)) {
            $out += (int) DB::table('employee_advances')
                ->where('subscriber_id', $subscriberId)
                ->whereNull('voided_at')
                ->where('account', $bucket)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('advance_date', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('advance_date', '<=', $to))
                ->sum('amount');

            $out += (int) DB::table('payroll_runs')
                ->where('subscriber_id', $subscriberId)
                ->whereNull('cancelled_at')
                ->where('payment_account', $bucket)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('paid_at', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('paid_at', '<=', $to))
                ->sum('total_net');
        }

        // Fixed assets: purchase price paid (out) and sale proceeds received (in)
        if (in_array($bucket, ['cash', 'bank'], true)) {
            $out += (int) DB::table('fixed_assets')
                ->where('subscriber_id', $subscriberId)
                ->whereNull('voided_at')
                ->where('payment_account', $bucket)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('acquired_at', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('acquired_at', '<=', $to))
                ->sum(DB::raw('cost + vat'));

            $in += (int) DB::table('fixed_assets')
                ->where('subscriber_id', $subscriberId)
                ->whereNull('voided_at')
                ->whereNotNull('disposed_at')
                ->where('disposal_account', $bucket)
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->when($from !== null, fn ($q) => $q->whereDate('disposed_at', '>=', $from))
                ->when($to !== null, fn ($q) => $q->whereDate('disposed_at', '<=', $to))
                ->sum(DB::raw('disposal_proceeds + disposal_vat'));
        }

        return ['in' => $in, 'out' => $out];
    }

    /**
     * Card sales still awaiting settlement per branch: captured mada/card payments up to $asOf minus every live settlement.
     *
     * @param  list<int>|null  $branchIds
     * @return array<int, array{mada: int, card: int}>
     */
    public function cardBalances(int $subscriberId, ?array $branchIds, string $asOf): array
    {
        $balances = [];

        $payments = DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->where('p.subscriber_id', $subscriberId)
            ->where('p.status', PaymentStatus::Captured->value)
            ->whereIn('p.method', [PaymentMethod::Mada->value, PaymentMethod::Card->value])
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->where('p.created_at', '<=', BusinessTime::dayEnd($asOf))
            ->groupBy('i.branch_id', 'p.method', 'i.type')
            ->selectRaw('i.branch_id, p.method, i.type, COALESCE(SUM(p.amount), 0) as amount')
            ->get();

        foreach ($payments as $row) {
            $branchId = (int) $row->branch_id;
            $network = $row->method === PaymentMethod::Mada->value ? 'mada' : 'card';
            $balances[$branchId] ??= ['mada' => 0, 'card' => 0];
            $balances[$branchId][$network] += $row->type === InvoiceType::Sale->value ? (int) $row->amount : -(int) $row->amount;
        }

        $settled = DB::table('card_settlements')
            ->where('subscriber_id', $subscriberId)
            ->whereNull('voided_at')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->groupBy('branch_id', 'network')
            ->selectRaw('branch_id, network, COALESCE(SUM(gross), 0) as gross')
            ->get();

        foreach ($settled as $row) {
            $branchId = (int) $row->branch_id;
            $balances[$branchId] ??= ['mada' => 0, 'card' => 0];
            $balances[$branchId][$row->network === 'mada' ? 'mada' : 'card'] -= (int) $row->gross;
        }

        return $balances;
    }

    /**
     * Tamara / Tabby sales the provider still owes per branch: captured payments up to $asOf minus every live settlement.
     *
     * @param  list<int>|null  $branchIds
     * @return array<int, array{tamara: int, tabby: int}>
     */
    public function providerBalances(int $subscriberId, ?array $branchIds, string $asOf): array
    {
        $empty = [BnplProvider::Tamara->value => 0, BnplProvider::Tabby->value => 0];
        $balances = [];

        $payments = DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->where('p.subscriber_id', $subscriberId)
            ->where('p.status', PaymentStatus::Captured->value)
            ->whereIn('p.method', array_keys($empty))
            ->whereIn('i.type', [InvoiceType::Sale->value, InvoiceType::Credit->value])
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->where('p.created_at', '<=', BusinessTime::dayEnd($asOf))
            ->groupBy('i.branch_id', 'p.method', 'i.type')
            ->selectRaw('i.branch_id, p.method, i.type, COALESCE(SUM(p.amount), 0) as amount')
            ->get();

        foreach ($payments as $row) {
            $balances[(int) $row->branch_id] ??= $empty;
            $balances[(int) $row->branch_id][$row->method] += $row->type === InvoiceType::Sale->value ? (int) $row->amount : -(int) $row->amount;
        }

        $settled = DB::table('provider_settlements')
            ->where('subscriber_id', $subscriberId)
            ->whereNull('voided_at')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->groupBy('branch_id', 'provider')
            ->selectRaw('branch_id, provider, COALESCE(SUM(gross), 0) as gross')
            ->get();

        foreach ($settled as $row) {
            $balances[(int) $row->branch_id] ??= $empty;
            $balances[(int) $row->branch_id][$row->provider] -= (int) $row->gross;
        }

        return $balances;
    }

    /**
     * @param  list<int>|null  $branchIds
     * @return list<array{branch_id: int, name: string, tamara: int, tabby: int}>
     */
    private function providerBalanceRows(Subscriber $subscriber, ?array $branchIds): array
    {
        $balances = $this->providerBalances($subscriber->id, $branchIds, Carbon::now(self::TIMEZONE)->toDateString());

        return Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->when($branchIds !== null, fn ($query) => $query->whereIn('id', $branchIds))
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (Branch $branch): array => [
                'branch_id' => (int) $branch->id,
                'name' => (string) $branch->name,
                'tamara' => $balances[$branch->id]['tamara'] ?? 0,
                'tabby' => $balances[$branch->id]['tabby'] ?? 0,
            ])
            ->values()
            ->all();
    }

    private function insurerReceipts(int $subscriberId, ?array $branchIds, ?string $from, ?string $to): int
    {
        $fromPayments = (int) DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->where('p.subscriber_id', $subscriberId)
            ->where('p.method', PaymentMethod::Insurance->value)
            ->where('p.status', PaymentStatus::Captured->value)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('i.branch_id', $branchIds))
            ->when($from !== null, fn ($q) => $q->where('p.updated_at', '>=', BusinessTime::dayStart($from)))
            ->when($to !== null, fn ($q) => $q->where('p.updated_at', '<=', BusinessTime::dayEnd($to)))
            ->sum('p.amount');

        // Claims paid without a captured insurance payment line still count
        $fromClaims = (int) DB::table('claims')
            ->where('subscriber_id', $subscriberId)
            ->whereNotNull('paid_at')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->when($from !== null, fn ($q) => $q->where('paid_at', '>=', BusinessTime::dayStart($from)))
            ->when($to !== null, fn ($q) => $q->where('paid_at', '<=', BusinessTime::dayEnd($to)))
            ->where(function ($q): void {
                $q->whereNull('invoice_id')
                    ->orWhereNotExists(function ($sub): void {
                        $sub->select(DB::raw(1))
                            ->from('payments')
                            ->whereColumn('payments.invoice_id', 'claims.invoice_id')
                            ->where('payments.method', PaymentMethod::Insurance->value)
                            ->where('payments.status', PaymentStatus::Captured->value);
                    });
            })
            ->sum(DB::raw('COALESCE(approved_amount, amount)'));

        return $fromPayments + $fromClaims;
    }

    private function mapPaymentMethodToBucket(string $method): ?string
    {
        return match ($method) {
            PaymentMethod::Cash->value => 'cash',
            PaymentMethod::Transfer->value => 'bank',
            PaymentMethod::Mada->value, PaymentMethod::Card->value => 'cards',
            PaymentMethod::Tamara->value, PaymentMethod::Tabby->value => 'providers',
            PaymentMethod::Insurance->value => null,
            default => null,
        };
    }

    /**
     * @param  array{from?: string|null, to?: string|null}  $filters
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(array $filters): array
    {
        $today = Carbon::now(self::TIMEZONE)->toDateString();
        $monthStart = Carbon::now(self::TIMEZONE)->startOfMonth()->toDateString();

        $from = filled($filters['from'] ?? null)
            ? Carbon::parse((string) $filters['from'], self::TIMEZONE)->toDateString()
            : $monthStart;
        $to = filled($filters['to'] ?? null)
            ? Carbon::parse((string) $filters['to'], self::TIMEZONE)->toDateString()
            : $today;

        if ($from > $to) {
            throw ValidationException::withMessages([
                'from' => ['The from date must be on or before the to date.'],
            ]);
        }

        return [$from, $to];
    }

    private function resolveCounterAccountId(Subscriber $subscriber, mixed $accountId): ?int
    {
        if (! filled($accountId)) {
            return null;
        }

        $account = LedgerAccount::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey((int) $accountId)
            ->first();

        if ($account === null || $account->is_group || ! $account->is_active || $account->treasury !== null) {
            throw ValidationException::withMessages([
                'counter_account_id' => ['The counter account must be an active leaf account other than cash or bank.'],
            ]);
        }

        return (int) $account->id;
    }

    private function lockedUntil(Subscriber $subscriber): ?string
    {
        $lock = AccountingPeriodLock::query()
            ->where('subscriber_id', $subscriber->id)
            ->value('locked_until');

        return $lock !== null ? Carbon::parse($lock)->toDateString() : null;
    }

    private function assertNotLocked(Subscriber $subscriber, string $date): void
    {
        $lockedUntil = $this->lockedUntil($subscriber);
        if ($lockedUntil !== null && $date !== '' && $date <= $lockedUntil) {
            throw ValidationException::withMessages([
                'date' => ['Accounting period is locked until '.$lockedUntil.'.'],
            ]);
        }

        $this->fiscalYearGuard->assertOpen($subscriber->id, $date);
    }

    private function assertOwnsEntry(User $user, TreasuryEntry $entry): void
    {
        $subscriber = $this->subscriberOrFail($user);
        if ((int) $entry->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
    }

    private function assertOwnsSettlement(User $user, ProviderSettlement $settlement): void
    {
        $subscriber = $this->subscriberOrFail($user);
        if ((int) $settlement->subscriber_id !== (int) $subscriber->id) {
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

    private function assertBranchVisible(User $user, int $branchId): void
    {
        if (! $user->canSeeBranch($branchId)) {
            throw ValidationException::withMessages([
                'branch_id' => ['You do not have access to this branch.'],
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
