<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\LedgerAccountRole;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\TreasuryAccount;
use App\Enums\Subscriber\TreasuryEntryKind;
use App\Models\Subscriber\CardSettlement;
use App\Models\Subscriber\Claim;
use App\Models\Subscriber\Expense;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\ProviderSettlement;
use App\Models\Subscriber\PurchaseInvoice;
use App\Models\Subscriber\PurchaseReturn;
use App\Models\Subscriber\StockReceipt;
use App\Models\Subscriber\SupplierPayment;
use App\Models\Subscriber\Transfer;
use App\Models\Subscriber\TreasuryEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Translates saved operations into automatic journal entries (no-op until the subscriber starts auto posting).
 */
class JournalPostingService
{
    public function __construct(private AutoJournalService $autoJournalService) {}

    public function postSale(Invoice $invoice, ?int $userId): void
    {
        $paid = 0;
        $lines = [];

        foreach ($this->capturedPayments($invoice) as $payment) {
            $paid += (int) $payment->amount;
            $lines[] = ['account' => $this->autoJournalService->paymentAccount($payment->method), 'debit' => (int) $payment->amount, 'description' => 'تحصيل '.$payment->method->value];
        }

        $insuranceShare = (int) $invoice->insurance_share;
        $costOfSales = $this->movementValue('invoice', (int) $invoice->id, [StockMovementType::Sale]);

        $lines[] = ['account' => LedgerAccountRole::InsuranceReceivable, 'debit' => $insuranceShare, 'description' => 'حصة شركة التأمين'];
        $lines[] = ['account' => LedgerAccountRole::CustomerReceivable, 'debit' => (int) $invoice->total - $insuranceShare - $paid, 'description' => 'المتبقي على العميل'];
        $lines[] = ['account' => LedgerAccountRole::SalesRevenue, 'credit' => (int) $invoice->taxable, 'description' => 'صافي المبيعات'];
        $lines[] = ['account' => LedgerAccountRole::VatOutput, 'credit' => (int) $invoice->vat, 'description' => 'ضريبة المخرجات'];
        $lines[] = ['account' => LedgerAccountRole::CostOfSales, 'debit' => $costOfSales, 'description' => 'تكلفة البضاعة المباعة'];
        $lines[] = ['account' => LedgerAccountRole::Inventory, 'credit' => $costOfSales, 'description' => 'صرف من المخزون'];

        $this->post($invoice, 'فاتورة مبيعات '.$invoice->number, $lines, $userId);
    }

    public function postCreditNote(Invoice $creditNote, ?int $userId): void
    {
        $refunded = 0;
        $lines = [
            ['account' => LedgerAccountRole::SalesReturns, 'debit' => (int) $creditNote->taxable, 'description' => 'مرتجع مبيعات'],
            ['account' => LedgerAccountRole::VatOutput, 'debit' => (int) $creditNote->vat, 'description' => 'عكس ضريبة المخرجات'],
        ];

        foreach ($this->capturedPayments($creditNote) as $payment) {
            $refunded += (int) $payment->amount;
            $lines[] = ['account' => $this->autoJournalService->paymentAccount($payment->method), 'credit' => (int) $payment->amount, 'description' => 'رد مبلغ للعميل'];
        }

        $insuranceShare = (int) $creditNote->insurance_share;
        $restockedCost = $this->movementValue('invoice', (int) $creditNote->id, [StockMovementType::Return]);

        $lines[] = ['account' => LedgerAccountRole::InsuranceReceivable, 'credit' => $insuranceShare, 'description' => 'تخفيض حصة شركة التأمين'];
        $lines[] = ['account' => LedgerAccountRole::CustomerReceivable, 'credit' => (int) $creditNote->total - $insuranceShare - $refunded, 'description' => 'تخفيض المتبقي على العميل'];
        $lines[] = ['account' => LedgerAccountRole::Inventory, 'debit' => $restockedCost, 'description' => 'إرجاع للمخزون'];
        $lines[] = ['account' => LedgerAccountRole::CostOfSales, 'credit' => $restockedCost, 'description' => 'عكس تكلفة المرتجع'];

        $this->post($creditNote, 'إشعار دائن '.$creditNote->number, $lines, $userId);
    }

    public function postDebitNote(Invoice $debitNote, ?int $userId): void
    {
        $this->post($debitNote, 'إشعار مدين '.$debitNote->number, [
            ['account' => LedgerAccountRole::CustomerReceivable, 'debit' => (int) $debitNote->total, 'description' => 'مستحق على العميل'],
            ['account' => LedgerAccountRole::SalesRevenue, 'credit' => (int) $debitNote->taxable, 'description' => 'إضافة على المبيعات'],
            ['account' => LedgerAccountRole::VatOutput, 'credit' => (int) $debitNote->vat, 'description' => 'ضريبة المخرجات'],
        ], $userId);
    }

    /**
     * @param  iterable<Payment>  $payments
     */
    public function postCustomerCollection(int $subscriberId, int $branchId, string $sourceType, int $sourceId, string $notes, iterable $payments, ?int $userId): void
    {
        $collected = 0;
        $lines = [];

        foreach ($payments as $payment) {
            if ($payment->status !== PaymentStatus::Captured) {
                continue;
            }

            $collected += (int) $payment->amount;
            $lines[] = ['account' => $this->autoJournalService->paymentAccount($payment->method), 'debit' => (int) $payment->amount, 'description' => 'تحصيل '.$payment->method->value];
        }

        $lines[] = ['account' => LedgerAccountRole::CustomerReceivable, 'credit' => $collected, 'description' => 'سداد من العميل'];

        $this->autoJournalService->post($subscriberId, $branchId, now(), $sourceType, $sourceId, $notes, $lines, $userId);
    }

    public function postClaimPayment(Claim $claim, int $amount, CarbonInterface $paidAt, ?int $userId): void
    {
        $this->autoJournalService->post(
            (int) $claim->subscriber_id,
            (int) $claim->branch_id,
            $paidAt,
            AutoJournalService::SOURCE_CLAIM_PAYMENT,
            (int) $claim->id,
            'تحصيل مطالبة تأمين '.$claim->number,
            [
                ['account' => TreasuryAccount::Bank, 'debit' => $amount, 'description' => 'تحويل شركة التأمين'],
                ['account' => LedgerAccountRole::InsuranceReceivable, 'credit' => $amount, 'description' => 'تخفيض مستحقات التأمين'],
            ],
            $userId,
        );
    }

    public function postClaimWriteOff(Claim $claim, int $amount, ?int $userId): void
    {
        $this->autoJournalService->post(
            (int) $claim->subscriber_id,
            (int) $claim->branch_id,
            now(),
            AutoJournalService::SOURCE_CLAIM_WRITEOFF,
            (int) $claim->id,
            'تحويل متبقي مطالبة '.$claim->number.' على العميل',
            [
                ['account' => LedgerAccountRole::CustomerReceivable, 'debit' => $amount, 'description' => 'رفض أو خصم شركة التأمين'],
                ['account' => LedgerAccountRole::InsuranceReceivable, 'credit' => $amount, 'description' => 'تخفيض مستحقات التأمين'],
            ],
            $userId,
        );
    }

    public function postPurchase(PurchaseInvoice $purchase, ?int $userId): void
    {
        $vat = (int) $purchase->vat;
        $total = (int) $purchase->total;

        $this->autoJournalService->post(
            (int) $purchase->subscriber_id,
            (int) $purchase->branch_id,
            $purchase->invoice_date ?? now(),
            AutoJournalService::SOURCE_PURCHASE_INVOICE,
            (int) $purchase->id,
            'فاتورة مشتريات '.$purchase->number,
            [
                ['account' => LedgerAccountRole::Inventory, 'debit' => $total - $vat, 'description' => 'بضاعة مشتراة'],
                ['account' => LedgerAccountRole::VatInput, 'debit' => $vat, 'description' => 'ضريبة المدخلات'],
                ['account' => LedgerAccountRole::SupplierPayable, 'credit' => $total, 'description' => 'مستحق للمورد'],
            ],
            $userId,
        );
    }

    /**
     * Stock leaves at its average cost; the gap to the supplier's price adjusts cost of sales so the average stays put.
     */
    public function postPurchaseReturn(PurchaseReturn $purchaseReturn, PurchaseInvoice $purchase, ?int $userId): void
    {
        $subtotal = (int) $purchaseReturn->subtotal;
        $stockCost = (int) $purchaseReturn->stock_cost;
        $refund = (int) $purchaseReturn->refund_amount;
        $lines = [
            ['account' => LedgerAccountRole::SupplierPayable, 'debit' => (int) $purchaseReturn->total, 'description' => 'مرتجع للمورد'],
            ['account' => LedgerAccountRole::VatInput, 'credit' => (int) $purchaseReturn->vat, 'description' => 'عكس ضريبة المدخلات'],
            ['account' => LedgerAccountRole::Inventory, 'credit' => $stockCost, 'description' => 'خروج من المخزون بمتوسط التكلفة'],
            ['account' => LedgerAccountRole::CostOfSales, 'credit' => $subtotal - $stockCost, 'description' => 'فرق سعر المرتجع عن متوسط التكلفة'],
        ];

        if ($refund > 0 && $purchaseReturn->refund_method !== null) {
            $lines[] = ['account' => $this->autoJournalService->supplierPaymentAccount($purchaseReturn->refund_method), 'debit' => $refund, 'description' => 'استرداد من المورد'];
            $lines[] = ['account' => LedgerAccountRole::SupplierPayable, 'credit' => $refund, 'description' => 'استرداد من المورد'];
        }

        $this->autoJournalService->post(
            (int) $purchaseReturn->subscriber_id,
            (int) $purchaseReturn->branch_id,
            $purchaseReturn->return_date ?? now(),
            AutoJournalService::SOURCE_PURCHASE_RETURN,
            (int) $purchaseReturn->id,
            'مرتجع مشتريات '.$purchaseReturn->number.' من فاتورة '.$purchase->number,
            $lines,
            $userId,
        );
    }

    public function postSupplierPayment(SupplierPayment $payment, PurchaseInvoice $purchase, ?int $userId): void
    {
        $amount = (int) $payment->amount;

        $this->autoJournalService->post(
            (int) $purchase->subscriber_id,
            (int) $purchase->branch_id,
            $payment->paid_at ?? now(),
            AutoJournalService::SOURCE_SUPPLIER_PAYMENT,
            (int) $payment->id,
            'سداد فاتورة مشتريات '.$purchase->number,
            [
                ['account' => LedgerAccountRole::SupplierPayable, 'debit' => $amount, 'description' => 'سداد للمورد'],
                ['account' => $this->autoJournalService->supplierPaymentAccount($payment->method), 'credit' => $amount, 'description' => 'دفع '.$payment->method->value],
            ],
            $userId,
        );
    }

    public function postStockReceipt(StockReceipt $receipt, ?int $userId): void
    {
        $value = $this->movementValue('stock_receipt', (int) $receipt->id, [StockMovementType::Receipt]);

        $this->autoJournalService->post(
            (int) $receipt->subscriber_id,
            (int) $receipt->branch_id,
            $receipt->received_at ?? now(),
            AutoJournalService::SOURCE_STOCK_RECEIPT,
            (int) $receipt->id,
            'سند استلام بضاعة '.$receipt->number,
            [
                ['account' => LedgerAccountRole::Inventory, 'debit' => $value, 'description' => 'بضاعة مستلمة'],
                ['account' => $receipt->supplier_id !== null ? LedgerAccountRole::SupplierPayable : LedgerAccountRole::Capital, 'credit' => $value, 'description' => 'مقابل البضاعة المستلمة'],
            ],
            $userId,
        );
    }

    /**
     * Stock added without a supplier (quick supply, opening stock) is booked against capital.
     */
    public function postStockAddedAgainstCapital(int $subscriberId, int $branchId, string $sourceType, int $sourceId, string $notes, int $value, ?int $userId): void
    {
        $this->autoJournalService->post($subscriberId, $branchId, now(), $sourceType, $sourceId, $notes, [
            ['account' => LedgerAccountRole::Inventory, 'debit' => $value, 'description' => 'إضافة للمخزون'],
            ['account' => LedgerAccountRole::Capital, 'credit' => $value, 'description' => 'تكلفة بضاعة مضافة بدون مورد'],
        ], $userId);
    }

    public function postProductImport(int $subscriberId, int $importId, ?int $userId): void
    {
        $valuesByBranch = DB::table('stock_movements')
            ->where('subscriber_id', $subscriberId)
            ->where('reference_type', 'product_import')
            ->where('reference_id', $importId)
            ->groupBy('branch_id')
            ->where('type', StockMovementType::Receipt->value)
            ->selectRaw('branch_id, COALESCE(SUM(ABS(qty) * COALESCE(unit_cost, 0)), 0) as value')
            ->pluck('value', 'branch_id');

        foreach ($valuesByBranch as $branchId => $value) {
            $this->postStockAddedAgainstCapital($subscriberId, (int) $branchId, AutoJournalService::SOURCE_PRODUCT_IMPORT, $importId, 'استيراد أصناف من ملف', (int) $value, $userId);
        }
    }

    public function postTransferSent(Transfer $transfer, ?int $userId): void
    {
        $value = $this->movementValue('transfer', (int) $transfer->id, [StockMovementType::TransferOut], (int) $transfer->from_branch_id);

        $this->autoJournalService->post(
            (int) $transfer->subscriber_id,
            (int) $transfer->from_branch_id,
            $transfer->sent_at ?? now(),
            AutoJournalService::SOURCE_TRANSFER,
            (int) $transfer->id,
            'إرسال تحويل مخزني '.$transfer->number,
            [
                ['account' => LedgerAccountRole::GoodsInTransit, 'debit' => $value, 'description' => 'بضاعة في الطريق'],
                ['account' => LedgerAccountRole::Inventory, 'credit' => $value, 'description' => 'صرف من مخزون الفرع'],
            ],
            $userId,
        );
    }

    /**
     * Clears goods in transit into the branch that took the stock (receiving branch, or the sender on cancel).
     */
    public function postTransferSettled(Transfer $transfer, int $branchId, bool $isCancellation, ?int $userId): void
    {
        $sent = $this->movementValue('transfer', (int) $transfer->id, [StockMovementType::TransferOut], (int) $transfer->from_branch_id);
        $received = $this->movementValue('transfer', (int) $transfer->id, [StockMovementType::TransferIn], $branchId);

        $this->autoJournalService->post(
            (int) $transfer->subscriber_id,
            $branchId,
            now(),
            AutoJournalService::SOURCE_TRANSFER,
            (int) $transfer->id,
            ($isCancellation ? 'إلغاء تحويل مخزني ' : 'استلام تحويل مخزني ').$transfer->number,
            [
                ['account' => LedgerAccountRole::Inventory, 'debit' => $received, 'description' => 'إضافة لمخزون الفرع'],
                ['account' => LedgerAccountRole::InventoryShortage, 'debit' => $sent - $received, 'description' => 'فرق الكمية المستلمة'],
                ['account' => LedgerAccountRole::GoodsInTransit, 'credit' => $sent, 'description' => 'تسوية بضاعة في الطريق'],
            ],
            $userId,
        );
    }

    public function postExpense(Expense $expense, ?int $userId): void
    {
        $this->autoJournalService->post(
            (int) $expense->subscriber_id,
            (int) $expense->branch_id,
            $expense->expense_date ?? now(),
            AutoJournalService::SOURCE_EXPENSE,
            (int) $expense->id,
            'مصروف: '.($expense->description ?? $expense->category->value),
            [
                ['account' => $this->autoJournalService->expenseAccount($expense->category), 'debit' => (int) $expense->amount, 'description' => $expense->description],
                ['account' => LedgerAccountRole::VatInput, 'debit' => (int) $expense->tax, 'description' => 'ضريبة المدخلات'],
                ['account' => $this->autoJournalService->expensePaymentAccount($expense->method), 'credit' => (int) $expense->total, 'description' => 'دفع '.$expense->method->value],
            ],
            $userId,
        );
    }

    public function postTreasuryEntry(TreasuryEntry $entry, ?int $userId): void
    {
        $amount = (int) $entry->amount;
        $counter = $entry->counter_account_id !== null ? (int) $entry->counter_account_id : LedgerAccountRole::OwnerCurrent;

        $lines = match ($entry->kind) {
            TreasuryEntryKind::In => [
                ['account' => $entry->account, 'debit' => $amount, 'description' => $entry->description],
                ['account' => $counter, 'credit' => $amount, 'description' => $entry->description],
            ],
            TreasuryEntryKind::Out => [
                ['account' => $counter, 'debit' => $amount, 'description' => $entry->description],
                ['account' => $entry->account, 'credit' => $amount, 'description' => $entry->description],
            ],
            TreasuryEntryKind::Transfer => [
                ['account' => $entry->target_account ?? $entry->account, 'debit' => $amount, 'description' => $entry->description],
                ['account' => $entry->account, 'credit' => $amount, 'description' => $entry->description],
            ],
        };

        $this->autoJournalService->post(
            (int) $entry->subscriber_id,
            (int) $entry->branch_id,
            $entry->entry_date ?? now(),
            AutoJournalService::SOURCE_TREASURY_ENTRY,
            (int) $entry->id,
            'سند خزينة: '.($entry->description ?? $entry->kind->value),
            $lines,
            $userId,
        );
    }

    public function postProviderSettlement(ProviderSettlement $settlement, ?int $userId): void
    {
        $gross = (int) $settlement->gross;
        $fee = (int) $settlement->fee;
        $feeTax = (int) $settlement->fee_tax;

        $this->autoJournalService->post(
            (int) $settlement->subscriber_id,
            (int) $settlement->branch_id,
            $settlement->settle_date ?? now(),
            AutoJournalService::SOURCE_PROVIDER_SETTLEMENT,
            (int) $settlement->id,
            'تسوية '.$settlement->provider->value,
            [
                ['account' => TreasuryAccount::Bank, 'debit' => $gross - $fee - $feeTax, 'description' => 'صافي التحويل للبنك'],
                ['account' => LedgerAccountRole::BankFees, 'debit' => $fee, 'description' => 'عمولة '.$settlement->provider->value],
                ['account' => LedgerAccountRole::VatInput, 'debit' => $feeTax, 'description' => 'ضريبة العمولة'],
                ['account' => LedgerAccountRole::BnplReceivable, 'credit' => $gross, 'description' => 'إجمالي المبيعات المسواة'],
            ],
            $userId,
        );
    }

    public function postCardSettlement(CardSettlement $settlement, ?int $userId): void
    {
        $label = $settlement->network->labelAr();

        $this->autoJournalService->post(
            (int) $settlement->subscriber_id,
            (int) $settlement->branch_id,
            $settlement->settle_date ?? now(),
            AutoJournalService::SOURCE_CARD_SETTLEMENT,
            (int) $settlement->id,
            'تسوية '.$label.($settlement->reference !== null ? ' - '.$settlement->reference : ''),
            [
                ['account' => TreasuryAccount::Bank, 'debit' => $settlement->netToBank(), 'description' => 'صافي التسوية في البنك'],
                ['account' => LedgerAccountRole::BankFees, 'debit' => (int) $settlement->fee, 'description' => 'عمولة '.$label],
                ['account' => LedgerAccountRole::VatInput, 'debit' => (int) $settlement->fee_tax, 'description' => 'ضريبة العمولة'],
                ['account' => $settlement->network->ledgerRole(), 'credit' => (int) $settlement->gross, 'description' => 'مبيعات '.$label.' المسواة'],
            ],
            $userId,
        );
    }

    public function reverse(int $subscriberId, string $sourceType, int $sourceId, ?int $userId, ?string $reason = null): void
    {
        $this->autoJournalService->reverse($subscriberId, $sourceType, $sourceId, $userId, $reason);
    }

    /**
     * @param  list<array{account: LedgerAccountRole|TreasuryAccount|int, debit?: int, credit?: int, description?: string|null}>  $lines
     */
    private function post(Invoice $invoice, string $notes, array $lines, ?int $userId): void
    {
        $this->autoJournalService->post(
            (int) $invoice->subscriber_id,
            (int) $invoice->branch_id,
            $invoice->issued_at ?? now(),
            AutoJournalService::SOURCE_INVOICE,
            (int) $invoice->id,
            $notes,
            $lines,
            $userId,
        );
    }

    /**
     * @return iterable<Payment>
     */
    private function capturedPayments(Invoice $invoice): iterable
    {
        return Payment::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Captured)
            ->where('method', '!=', PaymentMethod::Insurance)
            ->orderBy('id')
            ->get();
    }

    /**
     * Stock value (|qty| × unit cost) of the movements an operation produced; direction comes from the movement type.
     *
     * @param  list<StockMovementType>  $types
     */
    private function movementValue(string $referenceType, int $referenceId, array $types, ?int $branchId = null): int
    {
        return (int) DB::table('stock_movements')
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->whereIn('type', array_map(fn (StockMovementType $type): string => $type->value, $types))
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->selectRaw('COALESCE(SUM(ABS(qty) * COALESCE(unit_cost, 0)), 0) as value')
            ->value('value');
    }
}
