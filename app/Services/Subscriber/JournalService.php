<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\LedgerAccountType;
use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\AccountingPeriodLock;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JournalService
{
    private const TIMEZONE = 'Asia/Riyadh';

    /**
     * @var list<array{code: string, name: string, type: string, parent_code: string|null, treasury: string|null, role: string|null, is_group: bool, sort: int}>
     */
    public const DEFAULT_ACCOUNTS = [
        ['code' => '1', 'name' => 'الأصول', 'type' => 'asset', 'parent_code' => null, 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 1],
        ['code' => '11', 'name' => 'الأصول المتداولة', 'type' => 'asset', 'parent_code' => '1', 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 2],
        ['code' => '1110', 'name' => 'الصندوق النقدي', 'type' => 'asset', 'parent_code' => '11', 'treasury' => 'cash', 'role' => null, 'is_group' => false, 'sort' => 3],
        ['code' => '1120', 'name' => 'البنوك وحسابات التحصيل', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 4],
        ['code' => '1120201', 'name' => 'حساب مدى (تحت التسوية)', 'type' => 'asset', 'parent_code' => '1120', 'treasury' => null, 'role' => 'card_mada', 'is_group' => false, 'sort' => 5],
        ['code' => '1120202', 'name' => 'حساب فيزا (تحت التسوية)', 'type' => 'asset', 'parent_code' => '1120', 'treasury' => null, 'role' => 'card_visa', 'is_group' => false, 'sort' => 6],
        ['code' => '1120204', 'name' => 'مصرف الراجحي', 'type' => 'asset', 'parent_code' => '1120', 'treasury' => 'bank', 'role' => null, 'is_group' => false, 'sort' => 7],
        ['code' => '1130', 'name' => 'العهد', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 8],
        ['code' => '1130001', 'name' => 'عهد الموظفين', 'type' => 'asset', 'parent_code' => '1130', 'treasury' => null, 'role' => 'custody', 'is_group' => false, 'sort' => 9],
        ['code' => '1140', 'name' => 'سلف الموظفين', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => 'employee_advances', 'is_group' => false, 'sort' => 10],
        ['code' => '1150', 'name' => 'الضرائب المدينة', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 11],
        ['code' => '1150202', 'name' => 'ضريبة القيمة المضافة - مدخلات', 'type' => 'asset', 'parent_code' => '1150', 'treasury' => null, 'role' => 'vat_input', 'is_group' => false, 'sort' => 12],
        ['code' => '1160', 'name' => 'المخزون', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => 'inventory', 'is_group' => false, 'sort' => 13],
        ['code' => '1165', 'name' => 'بضاعة في الطريق بين الفروع', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => 'goods_in_transit', 'is_group' => false, 'sort' => 14],
        ['code' => '1170', 'name' => 'العملاء', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => 'customer_receivable', 'is_group' => false, 'sort' => 15],
        ['code' => '1175', 'name' => 'مستحقات شركات التأمين', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => 'insurance_receivable', 'is_group' => false, 'sort' => 16],
        ['code' => '1176', 'name' => 'مستحقات تمارا وتابي', 'type' => 'asset', 'parent_code' => '11', 'treasury' => null, 'role' => 'bnpl_receivable', 'is_group' => false, 'sort' => 17],
        ['code' => '1210', 'name' => 'الأصول الثابتة', 'type' => 'asset', 'parent_code' => '1', 'treasury' => null, 'role' => 'fixed_assets', 'is_group' => false, 'sort' => 18],
        ['code' => '1219', 'name' => 'مجمع إهلاك الأصول الثابتة', 'type' => 'asset', 'parent_code' => '1', 'treasury' => null, 'role' => 'accumulated_depreciation', 'is_group' => false, 'sort' => 19],
        ['code' => '2', 'name' => 'الخصوم', 'type' => 'liability', 'parent_code' => null, 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 20],
        ['code' => '2110', 'name' => 'الموردون', 'type' => 'liability', 'parent_code' => '2', 'treasury' => null, 'role' => 'supplier_payable', 'is_group' => false, 'sort' => 21],
        ['code' => '2120', 'name' => 'رواتب مستحقة', 'type' => 'liability', 'parent_code' => '2', 'treasury' => null, 'role' => 'salaries_payable', 'is_group' => false, 'sort' => 22],
        ['code' => '2130', 'name' => 'ضريبة القيمة المضافة - مخرجات', 'type' => 'liability', 'parent_code' => '2', 'treasury' => null, 'role' => 'vat_output', 'is_group' => false, 'sort' => 23],
        ['code' => '2135', 'name' => 'ضريبة القيمة المضافة المستحقة', 'type' => 'liability', 'parent_code' => '2', 'treasury' => null, 'role' => 'vat_payable', 'is_group' => false, 'sort' => 23],
        ['code' => '2140', 'name' => 'التأمينات الاجتماعية المستحقة', 'type' => 'liability', 'parent_code' => '2', 'treasury' => null, 'role' => null, 'is_group' => false, 'sort' => 24],
        ['code' => '3', 'name' => 'حقوق الملكية', 'type' => 'equity', 'parent_code' => null, 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 30],
        ['code' => '3100', 'name' => 'رأس المال', 'type' => 'equity', 'parent_code' => '3', 'treasury' => null, 'role' => 'capital', 'is_group' => false, 'sort' => 31],
        ['code' => '3200', 'name' => 'جاري المالك', 'type' => 'equity', 'parent_code' => '3', 'treasury' => null, 'role' => 'owner_current', 'is_group' => false, 'sort' => 32],
        ['code' => '3300', 'name' => 'الأرباح المرحّلة', 'type' => 'equity', 'parent_code' => '3', 'treasury' => null, 'role' => 'retained_earnings', 'is_group' => false, 'sort' => 33],
        ['code' => '4', 'name' => 'الإيرادات', 'type' => 'revenue', 'parent_code' => null, 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 40],
        ['code' => '4100', 'name' => 'المبيعات', 'type' => 'revenue', 'parent_code' => '4', 'treasury' => null, 'role' => 'sales_revenue', 'is_group' => false, 'sort' => 41],
        ['code' => '4110', 'name' => 'مرتجعات المبيعات', 'type' => 'revenue', 'parent_code' => '4', 'treasury' => null, 'role' => 'sales_returns', 'is_group' => false, 'sort' => 42],
        ['code' => '4900', 'name' => 'إيرادات أخرى', 'type' => 'revenue', 'parent_code' => '4', 'treasury' => null, 'role' => null, 'is_group' => false, 'sort' => 43],
        ['code' => '4910', 'name' => 'أرباح بيع الأصول الثابتة', 'type' => 'revenue', 'parent_code' => '4', 'treasury' => null, 'role' => 'asset_disposal_gain', 'is_group' => false, 'sort' => 44],
        ['code' => '5', 'name' => 'المصروفات', 'type' => 'expense', 'parent_code' => null, 'treasury' => null, 'role' => null, 'is_group' => true, 'sort' => 50],
        ['code' => '5010', 'name' => 'تكلفة المبيعات', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'cost_of_sales', 'is_group' => false, 'sort' => 50],
        ['code' => '5020', 'name' => 'عجز وتسويات المخزون', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'inventory_shortage', 'is_group' => false, 'sort' => 50],
        ['code' => '5110', 'name' => 'الرواتب والأجور', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'expense_salaries', 'is_group' => false, 'sort' => 51],
        ['code' => '5112', 'name' => 'عمولات المبيعات', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'expense_commissions', 'is_group' => false, 'sort' => 51],
        ['code' => '5115', 'name' => 'التأمينات الاجتماعية', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => null, 'is_group' => false, 'sort' => 52],
        ['code' => '5120', 'name' => 'الإيجار', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'expense_rent', 'is_group' => false, 'sort' => 53],
        ['code' => '5130', 'name' => 'الكهرباء والمياه والاتصالات', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'expense_utilities', 'is_group' => false, 'sort' => 54],
        ['code' => '5130109', 'name' => 'مصروفات بنكية', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'bank_fees', 'is_group' => false, 'sort' => 55],
        ['code' => '5140', 'name' => 'الصيانة', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'expense_maintenance', 'is_group' => false, 'sort' => 56],
        ['code' => '5150', 'name' => 'مصروفات نثرية', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'expense_general', 'is_group' => false, 'sort' => 57],
        ['code' => '5160', 'name' => 'التسويق والإعلان', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'expense_marketing', 'is_group' => false, 'sort' => 58],
        ['code' => '5170', 'name' => 'مصروف إهلاك الأصول الثابتة', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'depreciation_expense', 'is_group' => false, 'sort' => 59],
        ['code' => '5180', 'name' => 'خسائر استبعاد الأصول الثابتة', 'type' => 'expense', 'parent_code' => '5', 'treasury' => null, 'role' => 'asset_disposal_loss', 'is_group' => false, 'sort' => 60],
    ];

    public function __construct(
        private SequenceService $sequenceService,
        private TreasuryService $treasuryService,
        private AutoJournalService $autoJournalService,
        private FiscalYearGuard $fiscalYearGuard,
        private BankReconciliationService $bankReconciliationService,
    ) {}

    public function ensureDefaults(Subscriber $subscriber): void
    {
        $this->autoJournalService->ensureSystemAccounts($subscriber->id);
    }

    /**
     * @param  array{branch_id?: int|null, from?: string|null, to?: string|null}  $filters
     * @return array{entries: Collection<int, JournalEntry>, accounts: list<array<string, mixed>>, locked_until: string}
     */
    public function index(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);
        [$from, $to] = $this->resolveDateRange($filters);
        $branchId = filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null;
        $branchIds = $user->scopedBranchIds($branchId);

        $entries = JournalEntry::query()
            ->with(['branch', 'lines.account', 'lines.branch'])
            ->where('subscriber_id', $subscriber->id)
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get();

        return [
            'entries' => $entries,
            'accounts' => $this->accountsWithBalances($subscriber, $user, $branchId, $to),
            'locked_until' => $this->lockedUntil($subscriber) ?? '',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAccounts(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        return $this->accountsWithBalances(
            $subscriber,
            $user,
            null,
            Carbon::now(self::TIMEZONE)->toDateString(),
        );
    }

    /**
     * @param  array{branch_id?: int|null, from?: string|null, to?: string|null, account_id: int}  $filters
     * @return array{account: array<string, mixed>, opening: int, closing: int, lines: list<array<string, mixed>>, accounts: list<array<string, mixed>>}
     */
    public function ledger(User $user, array $filters): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);
        [$from, $to] = $this->resolveDateRange($filters);
        $branchId = filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null;
        $branchIds = $user->scopedBranchIds($branchId);
        $account = $this->accountOrFail($subscriber, (int) $filters['account_id']);

        if ($account->is_group) {
            throw ValidationException::withMessages([
                'account_id' => ['Ledger statements are only available for leaf accounts.'],
            ]);
        }

        $openingRaw = $this->journalSignedBalance($subscriber->id, $account->id, $branchIds, null, Carbon::parse($from, self::TIMEZONE)->subDay()->toDateString());
        $opening = $this->signedToDisplay($account->type, $openingRaw);

        $rows = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.subscriber_id', $subscriber->id)
            ->whereNull('je.voided_at')
            ->where('jl.account_id', $account->id)
            ->whereDate('je.entry_date', '>=', $from)
            ->whereDate('je.entry_date', '<=', $to)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->orderBy('je.entry_date')
            ->orderBy('je.id')
            ->orderBy('jl.sort')
            ->orderBy('jl.id')
            ->get([
                'je.id as entry_id',
                'je.number',
                'je.entry_date',
                'je.notes',
                'jl.debit',
                'jl.credit',
                'jl.description',
            ]);

        $running = $opening;
        $lines = [];
        foreach ($rows as $row) {
            $debit = (int) $row->debit;
            $credit = (int) $row->credit;
            $delta = $account->type->normalDebitPositive()
                ? ($debit - $credit)
                : ($credit - $debit);
            $running += $delta;
            $lines[] = [
                'entry_id' => (int) $row->entry_id,
                'number' => $row->number,
                'entry_date' => Carbon::parse($row->entry_date)->toDateString(),
                'notes' => $row->notes,
                'description' => $row->description,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $running,
            ];
        }

        $accounts = $this->accountsWithBalances($subscriber, $user, $branchId, $to);
        $accountPayload = collect($accounts)->firstWhere('id', $account->id)
            ?? $this->serializeAccount($account, 0, 0);

        return [
            'account' => $accountPayload,
            'opening' => $opening,
            'closing' => $running,
            'lines' => $lines,
            'accounts' => $accounts,
        ];
    }

    /**
     * @param  array{
     *     branch_id: int,
     *     entry_date: string,
     *     notes?: string|null,
     *     lines: list<array{account_id: int, debit?: int, credit?: int, description?: string|null, employee?: string|null, branch_id?: int|null}>
     * }  $data
     */
    public function createEntry(User $user, array $data): JournalEntry
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);
        $this->assertBranchOwned($subscriber, (int) $data['branch_id']);
        $this->assertNotLocked($subscriber, (string) $data['entry_date']);

        $lines = $this->normalizeLines($subscriber, $data['lines'] ?? []);

        return DB::transaction(function () use ($user, $subscriber, $data, $lines): JournalEntry {
            $number = $this->sequenceService->nextJournalNumber($subscriber->id);
            $total = (int) collect($lines)->sum('debit');

            $entry = JournalEntry::query()->create([
                'subscriber_id' => $subscriber->id,
                'branch_id' => (int) $data['branch_id'],
                'number' => $number,
                'entry_date' => $data['entry_date'],
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'total' => $total,
                'created_by' => $user->id,
            ]);

            foreach ($lines as $index => $line) {
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $line['account_id'],
                    'branch_id' => $line['branch_id'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'description' => $line['description'],
                    'employee' => $line['employee'],
                    'sort' => $index,
                ]);
            }

            return $entry->load(['branch', 'lines.account', 'lines.branch']);
        });
    }

    public function findEntry(User $user, JournalEntry $entry): JournalEntry
    {
        $this->assertOwnsEntry($user, $entry);

        return $entry->loadMissing(['branch', 'lines.account', 'lines.branch', 'creator']);
    }

    public function voidEntry(User $user, JournalEntry $entry, string $reason): JournalEntry
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsEntry($user, $entry);
        $this->assertNotLocked($subscriber, $entry->entry_date?->toDateString() ?? '');

        if ($entry->isVoided()) {
            throw ValidationException::withMessages([
                'entry' => ['This journal entry is already voided.'],
            ]);
        }

        if ($entry->isAutomatic() && $entry->source_type !== AutoJournalService::SOURCE_OPENING) {
            throw ValidationException::withMessages([
                'entry' => ['Automatic entries are reversed by cancelling their source operation.'],
            ]);
        }

        if ($this->bankReconciliationService->isAnyLineReconciled($entry->lines()->pluck('id')->map(fn ($id): int => (int) $id)->all())) {
            throw ValidationException::withMessages([
                'entry' => ['This entry is matched in a bank reconciliation; unmatch it first.'],
            ]);
        }

        $entry->forceFill([
            'voided_at' => now(),
            'void_reason' => trim($reason),
        ])->save();

        return $entry->loadMissing(['branch', 'lines.account', 'lines.branch']);
    }

    /**
     * @param  array{
     *     code: string,
     *     name: string,
     *     type: string,
     *     parent_code?: string|null,
     *     treasury?: string|null,
     *     role?: string|null,
     *     active?: bool|string|int|null
     * }  $data
     */
    public function createAccount(User $user, array $data): LedgerAccount
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $code = trim((string) $data['code']);
        $this->assertUniqueCode($subscriber->id, $code);

        $parent = $this->resolveParent($subscriber, $data['parent_code'] ?? null);
        $type = LedgerAccountType::from((string) $data['type']);

        $account = LedgerAccount::query()->create([
            'subscriber_id' => $subscriber->id,
            'code' => $code,
            'name' => trim((string) $data['name']),
            'type' => $type,
            'parent_id' => $parent?->id,
            'treasury' => filled($data['treasury'] ?? null) ? TreasuryAccount::from((string) $data['treasury']) : null,
            'role' => filled($data['role'] ?? null) ? LedgerAccountRole::from((string) $data['role']) : null,
            'is_group' => false,
            'is_system' => false,
            'is_active' => $this->boolish($data['active'] ?? true),
            'sort' => 100,
        ]);

        if ($parent !== null && ! $parent->is_group) {
            $parent->forceFill(['is_group' => true])->save();
        }

        return $account->load('parent');
    }

    /**
     * @param  array{
     *     code?: string,
     *     name?: string,
     *     type?: string,
     *     parent_code?: string|null,
     *     treasury?: string|null,
     *     role?: string|null,
     *     active?: bool|string|int|null
     * }  $data
     */
    public function updateAccount(User $user, LedgerAccount $account, array $data): LedgerAccount
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwnsAccount($user, $account);

        if (array_key_exists('code', $data)) {
            $code = trim((string) $data['code']);
            $this->assertUniqueCode($subscriber->id, $code, $account->id);
            $account->code = $code;
        }

        if (array_key_exists('name', $data)) {
            $account->name = trim((string) $data['name']);
        }

        if (array_key_exists('type', $data)) {
            $account->type = LedgerAccountType::from((string) $data['type']);
        }

        if (array_key_exists('parent_code', $data)) {
            $parent = $this->resolveParent($subscriber, $data['parent_code']);
            if ($parent !== null && $parent->id === $account->id) {
                throw ValidationException::withMessages([
                    'parent_code' => ['An account cannot be its own parent.'],
                ]);
            }
            $account->parent_id = $parent?->id;
            if ($parent !== null && ! $parent->is_group) {
                $parent->forceFill(['is_group' => true])->save();
            }
        }

        if (array_key_exists('treasury', $data)) {
            $account->treasury = filled($data['treasury']) ? TreasuryAccount::from((string) $data['treasury']) : null;
        }

        if (array_key_exists('role', $data)) {
            $account->role = filled($data['role']) ? LedgerAccountRole::from((string) $data['role']) : null;
        }

        if (array_key_exists('active', $data)) {
            $account->is_active = $this->boolish($data['active']);
        }

        $account->save();

        return $account->load('parent');
    }

    /**
     * Manual entries only: automatic postings mirror invoices and expenses the profit report already counts.
     *
     * @return array{expenses: int, income: int}
     */
    public function profitTotals(int $subscriberId, ?array $branchIds, Carbon $from, Carbon $to): array
    {
        $expenses = (int) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('ledger_accounts as la', 'la.id', '=', 'jl.account_id')
            ->where('je.subscriber_id', $subscriberId)
            ->whereNull('je.voided_at')
            ->whereNull('je.source_type')
            ->where('la.type', LedgerAccountType::Expense->value)
            ->whereDate('je.entry_date', '>=', $from->toDateString())
            ->whereDate('je.entry_date', '<=', $to->toDateString())
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->selectRaw('COALESCE(SUM(jl.debit) - SUM(jl.credit), 0) as net')
            ->value('net');

        $income = (int) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join('ledger_accounts as la', 'la.id', '=', 'jl.account_id')
            ->where('je.subscriber_id', $subscriberId)
            ->whereNull('je.voided_at')
            ->whereNull('je.source_type')
            ->where('la.type', LedgerAccountType::Revenue->value)
            ->whereDate('je.entry_date', '>=', $from->toDateString())
            ->whereDate('je.entry_date', '<=', $to->toDateString())
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->selectRaw('COALESCE(SUM(jl.credit) - SUM(jl.debit), 0) as net')
            ->value('net');

        return [
            'expenses' => max(0, $expenses),
            'income' => max(0, $income),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function accountsWithBalances(Subscriber $subscriber, User $user, ?int $branchId, string $asOf): array
    {
        $accounts = LedgerAccount::query()
            ->with('parent')
            ->where('subscriber_id', $subscriber->id)
            ->orderBy('sort')
            ->orderBy('code')
            ->get();

        $ops = $subscriber->auto_journal_started_at !== null
            ? ['cash' => 0, 'bank' => 0, 'mada' => 0, 'card' => 0, 'providers' => 0]
            : $this->operationalClosings($user, $branchId, $asOf);
        $branchIds = $user->scopedBranchIds($branchId);

        return $accounts->map(function (LedgerAccount $account) use ($subscriber, $branchIds, $asOf, $ops): array {
            $journalRaw = $this->journalSignedBalance($subscriber->id, $account->id, $branchIds, null, $asOf);
            $journalBalance = $this->signedToDisplay($account->type, $journalRaw);
            $operational = $this->operationalForAccount($account, $ops);

            return $this->serializeAccount($account, $journalBalance, $operational);
        })->values()->all();
    }

    /**
     * @param  array{cash: int, bank: int, mada: int, card: int, providers: int}  $ops
     */
    private function operationalForAccount(LedgerAccount $account, array $ops): int
    {
        if ($account->treasury === TreasuryAccount::Cash) {
            return $ops['cash'];
        }
        if ($account->treasury === TreasuryAccount::Bank) {
            return $ops['bank'];
        }
        if ($account->role === LedgerAccountRole::CardMada) {
            return $ops['mada'];
        }
        if ($account->role === LedgerAccountRole::CardVisa) {
            return $ops['card'];
        }
        if ($account->role === LedgerAccountRole::BnplReceivable) {
            return $ops['providers'];
        }

        return 0;
    }

    /**
     * @return array{cash: int, bank: int, mada: int, card: int, providers: int}
     */
    private function operationalClosings(User $user, ?int $branchId, string $asOf): array
    {
        $summary = $this->treasuryService->summary($user, [
            'branch_id' => $branchId,
            'from' => $asOf,
            'to' => $asOf,
        ]);

        $cards = $this->treasuryService->cardBalances((int) $user->subscriber_id, $user->scopedBranchIds($branchId), $asOf);

        // opening_total for a single day equals prior closing; use closing for that day
        return [
            'cash' => (int) ($summary['cash']['closing'] ?? 0),
            'bank' => (int) ($summary['bank']['closing'] ?? 0),
            'mada' => array_sum(array_column($cards, 'mada')),
            'card' => array_sum(array_column($cards, 'card')),
            'providers' => (int) ($summary['providers']['closing'] ?? 0),
        ];
    }

    /**
     * Raw signed balance: debits − credits (before type normal-balance flip).
     */
    /**
     * @param  list<int>|null  $branchIds
     */
    private function journalSignedBalance(int $subscriberId, int $accountId, ?array $branchIds, ?string $from, ?string $to): int
    {
        return (int) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('je.subscriber_id', $subscriberId)
            ->whereNull('je.voided_at')
            ->where('jl.account_id', $accountId)
            ->when($branchIds !== null, fn ($q) => $q->whereIn('je.branch_id', $branchIds))
            ->when($from !== null, fn ($q) => $q->whereDate('je.entry_date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->whereDate('je.entry_date', '<=', $to))
            ->selectRaw('COALESCE(SUM(jl.debit) - SUM(jl.credit), 0) as balance')
            ->value('balance');
    }

    private function signedToDisplay(LedgerAccountType $type, int $debitMinusCredit): int
    {
        return $type->normalDebitPositive()
            ? $debitMinusCredit
            : -$debitMinusCredit;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAccount(LedgerAccount $account, int $journalBalance, int $operational): array
    {
        return [
            'id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'type' => $account->type?->value,
            'parent_code' => $account->parent?->code,
            'parent_id' => $account->parent_id,
            'treasury' => $account->treasury?->value,
            'role' => $account->role?->value,
            'active' => (bool) $account->is_active,
            'group' => (bool) $account->is_group,
            'is_system' => (bool) $account->is_system,
            'journal_balance' => $journalBalance,
            'operational' => $operational,
            'balance' => $journalBalance + $operational,
            'created_at' => $account->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  list<array{account_id: int, debit?: int, credit?: int, description?: string|null, employee?: string|null, branch_id?: int|null}>  $lines
     * @return list<array{account_id: int, debit: int, credit: int, description: string|null, employee: string|null, branch_id: int|null}>
     */
    private function normalizeLines(Subscriber $subscriber, array $lines): array
    {
        $normalized = [];
        foreach ($lines as $line) {
            $debit = (int) ($line['debit'] ?? 0);
            $credit = (int) ($line['credit'] ?? 0);
            if ($debit <= 0 && $credit <= 0) {
                continue;
            }
            if ($debit > 0 && $credit > 0) {
                throw ValidationException::withMessages([
                    'lines' => ['A journal line cannot have both debit and credit.'],
                ]);
            }

            $account = $this->accountOrFail($subscriber, (int) $line['account_id']);
            if ($account->is_group || ! $account->is_active) {
                throw ValidationException::withMessages([
                    'lines' => ['Journal lines must use active leaf accounts.'],
                ]);
            }

            $branchId = filled($line['branch_id'] ?? null) ? (int) $line['branch_id'] : null;
            if ($branchId !== null) {
                $this->assertBranchOwned($subscriber, $branchId);
            }

            $normalized[] = [
                'account_id' => $account->id,
                'debit' => $debit,
                'credit' => $credit,
                'description' => filled($line['description'] ?? null) ? trim((string) $line['description']) : null,
                'employee' => filled($line['employee'] ?? null) ? trim((string) $line['employee']) : null,
                'branch_id' => $branchId,
            ];
        }

        if (count($normalized) < 2) {
            throw ValidationException::withMessages([
                'lines' => ['A journal entry requires at least two lines.'],
            ]);
        }

        $debitTotal = (int) collect($normalized)->sum('debit');
        $creditTotal = (int) collect($normalized)->sum('credit');
        if ($debitTotal !== $creditTotal || $debitTotal <= 0) {
            throw ValidationException::withMessages([
                'lines' => ['Journal entry debits and credits must balance.'],
            ]);
        }

        return $normalized;
    }

    private function resolveParent(Subscriber $subscriber, mixed $parentCode): ?LedgerAccount
    {
        if (! filled($parentCode)) {
            return null;
        }

        $parent = LedgerAccount::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('code', trim((string) $parentCode))
            ->first();

        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_code' => ['The selected parent account is invalid.'],
            ]);
        }

        return $parent;
    }

    private function assertUniqueCode(int $subscriberId, string $code, ?int $ignoreId = null): void
    {
        $exists = LedgerAccount::query()
            ->where('subscriber_id', $subscriberId)
            ->where('code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'code' => ['This account code is already used.'],
            ]);
        }
    }

    private function accountOrFail(Subscriber $subscriber, int $accountId): LedgerAccount
    {
        $account = LedgerAccount::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($accountId)
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'account_id' => ['The selected account is invalid.'],
            ]);
        }

        return $account;
    }

    private function boolish(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return ! in_array((string) $value, ['0', 'false', ''], true);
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

    private function assertOwnsEntry(User $user, JournalEntry $entry): void
    {
        $subscriber = $this->subscriberOrFail($user);
        if ((int) $entry->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
    }

    private function assertOwnsAccount(User $user, LedgerAccount $account): void
    {
        $subscriber = $this->subscriberOrFail($user);
        if ((int) $account->subscriber_id !== (int) $subscriber->id) {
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
