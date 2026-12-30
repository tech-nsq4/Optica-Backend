<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\ExpenseCategory;
use App\Enums\Subscriber\ExpensePaymentMethod;
use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\SupplierPaymentMethod;
use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Posts balanced journal entries for operations once a subscriber has started automatic accounting.
 */
class AutoJournalService
{
    private const TIMEZONE = 'Asia/Riyadh';

    public const SOURCE_OPENING = 'opening';

    public const SOURCE_INVOICE = 'invoice';

    public const SOURCE_ORDER_DELIVERY = 'order_delivery';

    public const SOURCE_PURCHASE_INVOICE = 'purchase_invoice';

    public const SOURCE_PURCHASE_RETURN = 'purchase_return';

    public const SOURCE_SUPPLIER_PAYMENT = 'supplier_payment';

    public const SOURCE_STOCK_RECEIPT = 'stock_receipt';

    public const SOURCE_STOCK_MOVEMENT = 'stock_movement';

    public const SOURCE_PRODUCT_IMPORT = 'product_import';

    public const SOURCE_COST_ASSIGNMENT = 'cost_assignment';

    public const SOURCE_TRANSFER = 'transfer';

    public const SOURCE_EXPENSE = 'expense';

    public const SOURCE_TREASURY_ENTRY = 'treasury_entry';

    public const SOURCE_PROVIDER_SETTLEMENT = 'provider_settlement';

    public const SOURCE_CARD_SETTLEMENT = 'card_settlement';

    public const SOURCE_EMPLOYEE_ADVANCE = 'employee_advance';

    public const SOURCE_PAYROLL = 'payroll';

    public const SOURCE_PAYROLL_PAYMENT = 'payroll_payment';

    public const SOURCE_FIXED_ASSET = 'fixed_asset';

    public const SOURCE_FIXED_ASSET_DISPOSAL = 'fixed_asset_disposal';

    public const SOURCE_DEPRECIATION = 'depreciation';

    public const SOURCE_CLAIM_PAYMENT = 'claim_payment';

    public const SOURCE_CLAIM_WRITEOFF = 'claim_writeoff';

    public const SOURCE_YEAR_CLOSING = 'year_closing';

    public const SOURCE_VAT_CLOSING = 'vat_closing';

    public const SOURCE_VAT_PAYMENT = 'vat_payment';

    public function __construct(
        private SequenceService $sequenceService,
        private FiscalYearGuard $fiscalYearGuard,
    ) {}

    public function isActive(int $subscriberId): bool
    {
        return Subscriber::query()
            ->whereKey($subscriberId)
            ->whereNotNull('auto_journal_started_at')
            ->exists();
    }

    /**
     * Lines may carry a negative amount; it is posted on the opposite side. Zero lines are dropped.
     *
     * @param  list<array{account: LedgerAccountRole|TreasuryAccount|int, debit?: int, credit?: int, description?: string|null}>  $lines
     */
    public function post(
        int $subscriberId,
        int $branchId,
        CarbonInterface|string $date,
        string $sourceType,
        int $sourceId,
        string $notes,
        array $lines,
        ?int $userId = null,
    ): ?JournalEntry {
        if (! $this->isActive($subscriberId)) {
            return null;
        }

        $entryDate = $this->toEntryDate($date);
        $this->fiscalYearGuard->assertOpen($subscriberId, $entryDate);

        return $this->record($subscriberId, $branchId, $entryDate, $sourceType, $sourceId, $notes, $lines, $userId);
    }

    /**
     * Posts a system entry regardless of the auto-journal start date or closed years (e.g. year closing).
     *
     * @param  list<array{account: LedgerAccountRole|TreasuryAccount|int, debit?: int, credit?: int, description?: string|null}>  $lines
     */
    public function record(
        int $subscriberId,
        int $branchId,
        CarbonInterface|string $date,
        string $sourceType,
        int $sourceId,
        string $notes,
        array $lines,
        ?int $userId = null,
    ): ?JournalEntry {
        $normalized = $this->normalizeLines($subscriberId, $lines);

        if ($normalized === []) {
            return null;
        }

        return $this->createEntry(
            subscriberId: $subscriberId,
            branchId: $branchId,
            entryDate: $this->toEntryDate($date),
            sourceType: $sourceType,
            sourceId: $sourceId,
            notes: $notes,
            lines: $normalized,
            userId: $userId,
        );
    }

    /**
     * Mirrors every live entry of a source with a reversing entry dated today, or on the entry's own date if that is later.
     */
    public function reverse(int $subscriberId, string $sourceType, int $sourceId, ?int $userId = null, ?string $reason = null): void
    {
        $entries = JournalEntry::query()
            ->with('lines')
            ->where('subscriber_id', $subscriberId)
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->whereNull('reverses_entry_id')
            ->whereNull('voided_at')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('journal_entries as reversal')
                    ->whereColumn('reversal.reverses_entry_id', 'journal_entries.id');
            })
            ->orderBy('id')
            ->get();

        $today = Carbon::now(self::TIMEZONE)->toDateString();

        foreach ($entries as $entry) {
            $lines = $entry->lines
                ->map(fn (JournalLine $line): array => [
                    'account_id' => (int) $line->account_id,
                    'debit' => (int) $line->credit,
                    'credit' => (int) $line->debit,
                    'description' => $line->description,
                ])
                ->values()
                ->all();

            $this->createEntry(
                subscriberId: $subscriberId,
                branchId: (int) $entry->branch_id,
                entryDate: max($today, Carbon::parse($entry->entry_date)->toDateString()),
                sourceType: $sourceType,
                sourceId: $sourceId,
                notes: trim('عكس قيد '.$entry->number.($reason !== null && $reason !== '' ? ' - '.$reason : '')),
                lines: $lines,
                userId: $userId,
                reversesEntryId: (int) $entry->id,
            );
        }
    }

    public function accountFor(int $subscriberId, LedgerAccountRole|TreasuryAccount $key): int
    {
        $accountId = $this->findAccountId($subscriberId, $key);

        if ($accountId === null) {
            $this->ensureSystemAccounts($subscriberId);
            $accountId = $this->findAccountId($subscriberId, $key);
        }

        if ($accountId === null) {
            throw new LogicException('No ledger account is configured for '.$key->value.'.');
        }

        return $accountId;
    }

    /**
     * Seeds the default chart for a new subscriber, or adds any role/treasury account an older chart is missing.
     */
    public function ensureSystemAccounts(int $subscriberId): void
    {
        $existing = LedgerAccount::query()
            ->where('subscriber_id', $subscriberId)
            ->get(['id', 'code', 'role', 'treasury', 'is_group']);

        $isFresh = $existing->isEmpty();

        /** @var array<string, int> $idsByCode */
        $idsByCode = $existing->pluck('id', 'code')->map(fn ($id): int => (int) $id)->all();
        $roles = $existing->pluck('role')->filter()->map(fn (LedgerAccountRole $role): string => $role->value)->all();
        $treasuries = $existing->pluck('treasury')->filter()->map(fn (TreasuryAccount $account): string => $account->value)->all();

        foreach (JournalService::DEFAULT_ACCOUNTS as $row) {
            if (! $isFresh) {
                if ($row['role'] === null && $row['treasury'] === null) {
                    continue;
                }

                if ($row['role'] !== null && in_array($row['role'], $roles, true)) {
                    continue;
                }

                if ($row['treasury'] !== null && in_array($row['treasury'], $treasuries, true)) {
                    continue;
                }

                $sameCode = $existing->firstWhere('code', $row['code']);
                if ($sameCode !== null && ! $sameCode->is_group && $sameCode->role === null && $sameCode->treasury === null) {
                    $sameCode->forceFill([
                        'role' => $row['role'],
                        'treasury' => $row['treasury'],
                    ])->save();
                    $this->rememberKey($row, $roles, $treasuries);

                    continue;
                }
            }

            $code = $row['code'];
            while (isset($idsByCode[$code])) {
                $code .= '1';
            }

            $account = LedgerAccount::query()->create([
                'subscriber_id' => $subscriberId,
                'code' => $code,
                'name' => $row['name'],
                'type' => $row['type'],
                'parent_id' => $row['parent_code'] !== null ? ($idsByCode[$row['parent_code']] ?? null) : null,
                'treasury' => $row['treasury'],
                'role' => $row['role'],
                'is_group' => $row['is_group'],
                'is_system' => true,
                'is_active' => true,
                'sort' => $row['sort'],
            ]);

            $idsByCode[$code] = (int) $account->id;
            $this->rememberKey($row, $roles, $treasuries);
        }
    }

    public function paymentAccount(PaymentMethod $method): LedgerAccountRole|TreasuryAccount
    {
        return match ($method) {
            PaymentMethod::Cash => TreasuryAccount::Cash,
            PaymentMethod::Mada => LedgerAccountRole::CardMada,
            PaymentMethod::Card => LedgerAccountRole::CardVisa,
            PaymentMethod::Transfer => TreasuryAccount::Bank,
            PaymentMethod::Insurance => LedgerAccountRole::InsuranceReceivable,
            PaymentMethod::Tamara, PaymentMethod::Tabby => LedgerAccountRole::BnplReceivable,
        };
    }

    public function supplierPaymentAccount(SupplierPaymentMethod $method): TreasuryAccount
    {
        return $method === SupplierPaymentMethod::Cash ? TreasuryAccount::Cash : TreasuryAccount::Bank;
    }

    public function expensePaymentAccount(ExpensePaymentMethod $method): TreasuryAccount
    {
        return $method === ExpensePaymentMethod::Cash ? TreasuryAccount::Cash : TreasuryAccount::Bank;
    }

    public function expenseAccount(ExpenseCategory $category): LedgerAccountRole
    {
        return match ($category) {
            ExpenseCategory::Rent => LedgerAccountRole::ExpenseRent,
            ExpenseCategory::Salaries => LedgerAccountRole::ExpenseSalaries,
            ExpenseCategory::Utilities => LedgerAccountRole::ExpenseUtilities,
            ExpenseCategory::Maintenance => LedgerAccountRole::ExpenseMaintenance,
            ExpenseCategory::Marketing => LedgerAccountRole::ExpenseMarketing,
            ExpenseCategory::Supplies, ExpenseCategory::Other => LedgerAccountRole::ExpenseGeneral,
        };
    }

    /**
     * @param  list<array{account_id: int, debit: int, credit: int, description: string|null}>  $lines
     */
    private function createEntry(
        int $subscriberId,
        int $branchId,
        string $entryDate,
        string $sourceType,
        int $sourceId,
        string $notes,
        array $lines,
        ?int $userId,
        ?int $reversesEntryId = null,
    ): JournalEntry {
        $debitTotal = array_sum(array_column($lines, 'debit'));
        $creditTotal = array_sum(array_column($lines, 'credit'));

        if ($debitTotal !== $creditTotal) {
            throw new LogicException("Unbalanced automatic entry for {$sourceType} #{$sourceId}: {$debitTotal} != {$creditTotal}.");
        }

        return DB::transaction(function () use ($subscriberId, $branchId, $entryDate, $sourceType, $sourceId, $notes, $lines, $userId, $reversesEntryId, $debitTotal): JournalEntry {
            $entry = JournalEntry::query()->create([
                'subscriber_id' => $subscriberId,
                'branch_id' => $branchId,
                'number' => $this->sequenceService->nextJournalNumber($subscriberId),
                'entry_date' => $entryDate,
                'notes' => mb_substr($notes, 0, 255),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'reverses_entry_id' => $reversesEntryId,
                'total' => $debitTotal,
                'created_by' => $userId,
            ]);

            foreach ($lines as $index => $line) {
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $line['account_id'],
                    'branch_id' => $branchId,
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'description' => $line['description'] !== null ? mb_substr($line['description'], 0, 255) : null,
                    'sort' => $index,
                ]);
            }

            return $entry;
        });
    }

    /**
     * @param  list<array{account: LedgerAccountRole|TreasuryAccount|int, debit?: int, credit?: int, description?: string|null}>  $lines
     * @return list<array{account_id: int, debit: int, credit: int, description: string|null}>
     */
    private function normalizeLines(int $subscriberId, array $lines): array
    {
        $normalized = [];

        foreach ($lines as $line) {
            $net = (int) ($line['debit'] ?? 0) - (int) ($line['credit'] ?? 0);

            if ($net === 0) {
                continue;
            }

            $accountId = is_int($line['account'])
                ? $line['account']
                : $this->accountFor($subscriberId, $line['account']);

            $normalized[] = [
                'account_id' => $accountId,
                'debit' => max($net, 0),
                'credit' => max(-$net, 0),
                'description' => $line['description'] ?? null,
            ];
        }

        return $normalized;
    }

    private function findAccountId(int $subscriberId, LedgerAccountRole|TreasuryAccount $key): ?int
    {
        $id = LedgerAccount::query()
            ->where('subscriber_id', $subscriberId)
            ->where($key instanceof TreasuryAccount ? 'treasury' : 'role', $key->value)
            ->where('is_group', false)
            ->orderByDesc('is_active')
            ->orderBy('sort')
            ->orderBy('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    private function toEntryDate(CarbonInterface|string $date): string
    {
        if ($date instanceof CarbonInterface) {
            return $date->copy()->timezone(self::TIMEZONE)->toDateString();
        }

        return Carbon::parse($date, self::TIMEZONE)->toDateString();
    }

    /**
     * @param  array{role: string|null, treasury: string|null}  $row
     * @param  list<string>  $roles
     * @param  list<string>  $treasuries
     */
    private function rememberKey(array $row, array &$roles, array &$treasuries): void
    {
        if ($row['role'] !== null) {
            $roles[] = $row['role'];
        }

        if ($row['treasury'] !== null) {
            $treasuries[] = $row['treasury'];
        }
    }
}
