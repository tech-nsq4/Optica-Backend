<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\PurchaseInvoiceStatus;
use App\Enums\Subscriber\TreasuryAccount;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AutoJournalStartService
{
    private const TIMEZONE = 'Asia/Riyadh';

    public function __construct(
        private AutoJournalService $autoJournalService,
        private TreasuryService $treasuryService,
        private FixedAssetService $fixedAssetService,
    ) {}

    /**
     * @return array{started_at: string|null, opening_entries: Collection<int, JournalEntry>}
     */
    public function status(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);

        return [
            'started_at' => $subscriber->auto_journal_started_at?->toIso8601String(),
            'opening_entries' => $this->openingEntries($subscriber),
        ];
    }

    /**
     * Books today's balances per branch as opening entries, then turns on automatic postings.
     *
     * @return array{started_at: string|null, opening_entries: Collection<int, JournalEntry>}
     */
    public function start(User $user): array
    {
        $subscriber = $this->subscriberOrFail($user);

        if (! $user->isOwner()) {
            abort(403, 'Only the account owner can start automatic journal entries.');
        }

        if ($subscriber->auto_journal_started_at !== null) {
            throw ValidationException::withMessages([
                'auto_journal' => ['Automatic journal entries are already running.'],
            ]);
        }

        $today = Carbon::now(self::TIMEZONE)->toDateString();
        $fixedAssets = $this->fixedAssetService->heldBalances($subscriber->id);
        $balances = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Branch $branch): array => [$branch->id => [
                ...$this->openingBalances($user, $subscriber->id, (int) $branch->id, $today),
                'fixed_assets' => $fixedAssets[$branch->id]['cost'] ?? 0,
                'accumulated_depreciation' => $fixedAssets[$branch->id]['accumulated'] ?? 0,
            ]]);

        DB::transaction(function () use ($subscriber, $user, $balances, $today): void {
            $this->autoJournalService->ensureSystemAccounts($subscriber->id);
            $subscriber->forceFill(['auto_journal_started_at' => now()])->save();

            foreach ($balances as $branchId => $balance) {
                $assets = $balance['cash'] + $balance['bank'] + $balance['mada'] + $balance['card'] + $balance['providers'] + $balance['inventory']
                    + $balance['customers'] + $balance['insurance'] + $balance['fixed_assets'] - $balance['accumulated_depreciation'];

                $this->autoJournalService->post(
                    subscriberId: $subscriber->id,
                    branchId: (int) $branchId,
                    date: $today,
                    sourceType: AutoJournalService::SOURCE_OPENING,
                    sourceId: (int) $branchId,
                    notes: 'القيد الافتتاحي لبدء القيود التلقائية',
                    lines: [
                        ['account' => TreasuryAccount::Cash, 'debit' => $balance['cash'], 'description' => 'رصيد الصندوق'],
                        ['account' => TreasuryAccount::Bank, 'debit' => $balance['bank'], 'description' => 'رصيد البنك'],
                        ['account' => LedgerAccountRole::CardMada, 'debit' => $balance['mada'], 'description' => 'رصيد مدى تحت التسوية'],
                        ['account' => LedgerAccountRole::CardVisa, 'debit' => $balance['card'], 'description' => 'رصيد فيزا وماستركارد تحت التسوية'],
                        ['account' => LedgerAccountRole::BnplReceivable, 'debit' => $balance['providers'], 'description' => 'مستحقات تمارا وتابي'],
                        ['account' => LedgerAccountRole::Inventory, 'debit' => $balance['inventory'], 'description' => 'قيمة المخزون بمتوسط التكلفة'],
                        ['account' => LedgerAccountRole::CustomerReceivable, 'debit' => $balance['customers'], 'description' => 'المتبقي على العملاء'],
                        ['account' => LedgerAccountRole::InsuranceReceivable, 'debit' => $balance['insurance'], 'description' => 'مستحقات شركات التأمين'],
                        ['account' => LedgerAccountRole::FixedAssets, 'debit' => $balance['fixed_assets'], 'description' => 'تكلفة الأصول الثابتة'],
                        ['account' => LedgerAccountRole::AccumulatedDepreciation, 'credit' => $balance['accumulated_depreciation'], 'description' => 'مجمع إهلاك الأصول الثابتة'],
                        ['account' => LedgerAccountRole::SupplierPayable, 'credit' => $balance['suppliers'], 'description' => 'المستحق للموردين'],
                        ['account' => LedgerAccountRole::Capital, 'credit' => $assets - $balance['suppliers'], 'description' => 'صافي الأرصدة الافتتاحية'],
                    ],
                    userId: $user->id,
                );
            }
        });

        return $this->status($user);
    }

    /**
     * @return array{cash: int, bank: int, mada: int, card: int, providers: int, inventory: int, customers: int, insurance: int, suppliers: int}
     */
    private function openingBalances(User $user, int $subscriberId, int $branchId, string $today): array
    {
        $treasury = $this->treasuryService->summary($user, [
            'branch_id' => $branchId,
            'from' => $today,
            'to' => $today,
        ]);

        $cards = $this->treasuryService->cardBalances($subscriberId, [$branchId], $today)[$branchId] ?? ['mada' => 0, 'card' => 0];

        $inventory = (int) DB::table('stock as s')
            ->join('products as p', 'p.id', '=', 's.product_id')
            ->where('s.subscriber_id', $subscriberId)
            ->where('s.branch_id', $branchId)
            ->where('p.track_stock', true)
            ->where('s.qty', '>', 0)
            ->selectRaw('COALESCE(SUM(s.qty * COALESCE(NULLIF(s.avg_cost, 0), p.cost, 0)), 0) as value')
            ->value('value');

        $customers = DB::table('invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('branch_id', $branchId)
            ->groupBy('type')
            ->selectRaw('type, COALESCE(SUM(total), 0) as total, COALESCE(SUM(insurance_share), 0) as insurance_share, COALESCE(SUM(paid), 0) as paid')
            ->get()
            ->sum(function (object $row): int {
                $outstanding = (int) $row->total - (int) $row->insurance_share - (int) $row->paid;

                return $row->type === InvoiceType::Credit->value ? -$outstanding : $outstanding;
            });

        $insurance = (int) DB::table('payments as p')
            ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->where('i.subscriber_id', $subscriberId)
            ->where('i.branch_id', $branchId)
            ->where('p.method', PaymentMethod::Insurance->value)
            ->where('p.status', PaymentStatus::Pending->value)
            ->sum('p.amount');

        $purchases = DB::table('purchase_invoices')
            ->where('subscriber_id', $subscriberId)
            ->where('branch_id', $branchId)
            ->where('status', PurchaseInvoiceStatus::Posted->value)
            ->selectRaw('COALESCE(SUM(total), 0) as total, COALESCE(SUM(returned), 0) as returned, COALESCE(SUM(paid), 0) as paid')
            ->first();
        $suppliers = (int) $purchases->total - (int) $purchases->returned - (int) $purchases->paid;

        return [
            'cash' => (int) ($treasury['cash']['closing'] ?? 0),
            'bank' => (int) ($treasury['bank']['closing'] ?? 0),
            'mada' => $cards['mada'],
            'card' => $cards['card'],
            'providers' => (int) ($treasury['providers']['closing'] ?? 0),
            'inventory' => $inventory,
            'customers' => max(0, $customers),
            'insurance' => $insurance,
            'suppliers' => max(0, $suppliers),
        ];
    }

    /**
     * @return Collection<int, JournalEntry>
     */
    private function openingEntries(Subscriber $subscriber): Collection
    {
        return JournalEntry::query()
            ->with(['branch', 'lines.account', 'lines.branch'])
            ->where('subscriber_id', $subscriber->id)
            ->where('source_type', AutoJournalService::SOURCE_OPENING)
            ->whereNull('reverses_entry_id')
            ->orderBy('id')
            ->get();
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
