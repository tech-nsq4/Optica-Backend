<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\ReturnReason;
use App\Enums\Subscriber\SequenceType;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\ZatcaDocumentStatus;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    private const MANAGER_APPROVAL_HALALAS = 100000;

    public function __construct(
        private SequenceService $sequenceService,
        private StockService $stockService,
        private InvoiceService $invoiceService,
        private AuditLogger $auditLogger,
        private SalesCommissionService $salesCommissionService,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
    ) {}

    /**
     * @return array{
     *     invoice: Invoice,
     *     lines: list<array<string, mixed>>,
     *     already_refunded: int,
     *     requires_approval_above: int
     * }
     */
    public function context(User $user, Invoice $invoice): array
    {
        $invoice = $this->invoiceService->findForSubscriber($user, $invoice);
        $this->assertSaleInvoice($invoice);
        $invoice->loadMissing('lines.product');

        $alreadyRefunded = $this->alreadyRefundedToCustomer($invoice);

        $lines = $invoice->lines->map(function (InvoiceLine $line): array {
            $returnedQty = $this->returnedQtyForLine($line->id);
            $remainingQty = max(0, (int) $line->qty - $returnedQty);
            $product = $line->product;
            $qty = (int) $line->qty;
            $unitTaxable = $qty > 0 ? (int) round((int) $line->taxable / $qty) : 0;
            $unitVat = $qty > 0 ? (int) round($unitTaxable * (int) $line->vat_rate / 100) : 0;

            return [
                'invoice_line_id' => $line->id,
                'product_id' => $line->product_id,
                'sku' => $line->sku,
                'name' => $line->name,
                'sold_qty' => $qty,
                'returned_qty' => $returnedQty,
                'remaining_qty' => $remainingQty,
                'unit_price' => (int) $line->unit_price,
                'unit_taxable' => $unitTaxable,
                'unit_vat' => $unitVat,
                'unit_total' => $unitTaxable + $unitVat,
                'vat_rate' => (int) $line->vat_rate,
                'made_to_order' => (bool) ($product?->made_to_order ?? false),
                'track_stock' => (bool) ($product?->track_stock ?? false),
                'returnable' => $remainingQty > 0,
            ];
        })->values()->all();

        return [
            'invoice' => $invoice,
            'lines' => $lines,
            'already_refunded' => $alreadyRefunded,
            'paid' => (int) $invoice->paid,
            'insurance_share' => (int) $invoice->insurance_share,
            'requires_approval_above' => $this->returnApprovalThreshold($user),
        ];
    }

    /**
     * @param  array{
     *     lines: list<array{invoice_line_id: int, qty: int, restock?: bool}>,
     *     reason: string,
     *     note?: string|null,
     *     refund_method: string,
     *     approval_pin?: string|null
     * }  $data
     */
    public function createCreditNote(User $user, Invoice $invoice, array $data): Invoice
    {
        $invoice = $this->invoiceService->findForSubscriber($user, $invoice);
        $this->assertSaleInvoice($invoice);
        $this->accountingPeriodGuard->assertTodayOpen((int) $invoice->subscriber_id);

        $reason = ReturnReason::from((string) $data['reason']);
        $refundMethod = (string) $data['refund_method'];
        $note = filled($data['note'] ?? null) ? (string) $data['note'] : null;
        $linesInput = array_values($data['lines']);

        if ($linesInput === []) {
            throw ValidationException::withMessages([
                'lines' => ['Select at least one line to return.'],
            ]);
        }

        return DB::transaction(function () use ($user, $invoice, $linesInput, $reason, $note, $refundMethod, $data): Invoice {
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $locked->load(['lines.product', 'branch', 'customer']);

            $built = [];
            $gross = 0;
            $taxable = 0;
            $vat = 0;
            $total = 0;

            foreach ($linesInput as $index => $row) {
                $line = $locked->lines->firstWhere('id', (int) $row['invoice_line_id']);
                if ($line === null) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.invoice_line_id" => ['Invoice line not found on this invoice.'],
                    ]);
                }

                $qty = (int) $row['qty'];
                $returnedQty = $this->returnedQtyForLine($line->id);
                $remaining = (int) $line->qty - $returnedQty;

                if ($qty < 1 || $qty > $remaining) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.qty" => ["Return qty must be between 1 and {$remaining}."],
                    ]);
                }

                $product = $line->product;
                if ($product?->made_to_order === true && $reason !== ReturnReason::ManufacturingDefect) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.invoice_line_id" => ['Made-to-order items can only be returned for manufacturing defects.'],
                    ]);
                }

                $unitTaxable = (int) round((int) $line->taxable / (int) $line->qty);
                $lineTaxable = $unitTaxable * $qty;
                $lineVat = (int) round($lineTaxable * (int) $line->vat_rate / 100);
                $lineTotal = $lineTaxable + $lineVat;
                $lineGross = (int) $line->unit_price * $qty;
                $lineDiscount = max(0, $lineGross - $lineTaxable);

                $gross += $lineGross;
                $taxable += $lineTaxable;
                $vat += $lineVat;
                $total += $lineTotal;

                $built[] = [
                    'line' => $line,
                    'product' => $product,
                    'qty' => $qty,
                    'restock' => (bool) ($row['restock'] ?? true),
                    'gross' => $lineGross,
                    'discount' => $lineDiscount,
                    'taxable' => $lineTaxable,
                    'vat' => $lineVat,
                    'total' => $lineTotal,
                    'sort' => $index + 1,
                ];
            }

            $this->assertReturnAllowed($user, $total, $refundMethod, $data);

            $insurancePart = $locked->total > 0
                ? (int) round($total * ((int) $locked->insurance_share / (int) $locked->total))
                : 0;
            $insurancePart = min($insurancePart, $total);

            $alreadyRefunded = $this->alreadyRefundedToCustomer($locked);
            $customerRefundable = max(0, (int) $locked->paid - $alreadyRefunded);
            $customerRefund = min(max(0, $total - $insurancePart), $customerRefundable);
            $refundsByMethod = $this->refundsByMethod($locked, $customerRefund, $refundMethod);

            if (isset($refundsByMethod[PaymentMethod::Cash->value])) {
                $this->assertCashRefundAllowed($user);
            }

            $subscriber = $user->subscriber;
            if ($subscriber === null) {
                throw ValidationException::withMessages([
                    'subscriber' => ['Subscriber context is missing.'],
                ]);
            }

            $seq = $this->sequenceService->next($subscriber->id, $locked->branch_id, SequenceType::Credit);
            $number = $this->sequenceService->formatCreditNumber(
                $locked->branch_id,
                (string) $locked->branch->code,
                $seq,
            );

            $credit = Invoice::query()->create([
                'uuid' => (string) Str::uuid(),
                'subscriber_id' => $subscriber->id,
                'branch_id' => $locked->branch_id,
                'customer_id' => $locked->customer_id,
                'original_invoice_id' => $locked->id,
                'number' => $number,
                'type' => InvoiceType::Credit,
                'subtype' => $locked->subtype,
                'idempotency_key' => (string) Str::uuid(),
                'gross' => $gross,
                'discount' => max(0, $gross - $taxable),
                'taxable' => $taxable,
                'vat' => $vat,
                'total' => $total,
                'insurance_share' => $insurancePart,
                'paid' => $customerRefund,
                'payment_status' => $customerRefund > 0
                    ? InvoicePaymentStatus::Refunded
                    : InvoicePaymentStatus::Unpaid,
                'return_reason' => $reason->value,
                'return_note' => $note,
                'seller_snapshot' => $locked->seller_snapshot,
                'buyer_snapshot' => $locked->buyer_snapshot,
                'zatca_status' => ZatcaDocumentStatus::Pending,
                'issued_at' => now(),
                'cashier_id' => $user->id,
                'salesperson_id' => $locked->salesperson_id,
                'commission_rate' => $locked->commission_rate,
                'commission_amount' => $this->salesCommissionService->amountFor($taxable, $locked->commission_rate),
            ]);

            foreach ($built as $row) {
                /** @var InvoiceLine $source */
                $source = $row['line'];

                $restocked = (bool) ($row['restock'] ?? true);
                $unitCost = $source->unit_cost !== null
                    ? (int) $source->unit_cost
                    : ($row['product'] instanceof Product && $row['product']->cost !== null
                        ? (int) $row['product']->cost
                        : null);

                InvoiceLine::query()->create([
                    'invoice_id' => $credit->id,
                    'product_id' => $source->product_id,
                    'original_invoice_line_id' => $source->id,
                    'sku' => $source->sku,
                    'name' => $source->name,
                    'qty' => $row['qty'],
                    'unit_price' => $source->unit_price,
                    'unit_cost' => $unitCost,
                    'discount' => $row['discount'],
                    'taxable' => $row['taxable'],
                    'vat_category' => $source->vat_category,
                    'vat_rate' => $source->vat_rate,
                    'vat' => $row['vat'],
                    'total' => $row['total'],
                    'sort' => $row['sort'],
                    'restocked' => $restocked,
                ]);

                if ($restocked && $row['product'] instanceof Product && $row['product']->track_stock) {
                    $this->stockService->move(
                        product: $row['product'],
                        branchId: $locked->branch_id,
                        qtyDelta: (int) $row['qty'],
                        type: StockMovementType::Return,
                        userId: $user->id,
                        unitCost: $unitCost ?? $row['product']->cost,
                        referenceType: 'invoice',
                        referenceId: $credit->id,
                    );
                }
            }

            foreach ($refundsByMethod as $method => $amount) {
                Payment::query()->create([
                    'subscriber_id' => $subscriber->id,
                    'invoice_id' => $credit->id,
                    'method' => PaymentMethod::from($method),
                    'amount' => $amount,
                    'reference' => null,
                    'status' => PaymentStatus::Captured,
                    'meta' => [
                        'refund_method' => $refundMethod,
                        'original_invoice_id' => $locked->id,
                    ],
                    'user_id' => $user->id,
                ]);
            }

            if ($customerRefund > 0 && $customerRefund + $alreadyRefunded >= (int) $locked->paid) {
                $locked->forceFill([
                    'payment_status' => InvoicePaymentStatus::Refunded,
                ])->save();
            }

            $this->journalPostingService->postCreditNote($credit, $user->id);

            $credit = $credit->load(['lines', 'payments', 'customer', 'branch', 'originalInvoice', 'salesperson']);

            $this->auditLogger->record($user, 'return.credit_created', $credit, null, [
                'number' => $credit->number,
                'total' => (int) $credit->total,
                'original_invoice_id' => $locked->id,
            ]);

            return $credit;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertReturnAllowed(User $user, int $total, string $refundMethod, array $data): void
    {
        if ($refundMethod === 'cash') {
            $this->assertCashRefundAllowed($user);
        }

        $threshold = $this->returnApprovalThreshold($user);

        if ($total <= $threshold) {
            return;
        }

        if ($user->role_id !== null) {
            if (! $user->hasPermission('returns.approve')) {
                throw ValidationException::withMessages([
                    'approval' => ['returns.approve permission is required for returns above the allowed limit.'],
                ]);
            }

            return;
        }

        if (blank($data['approval_pin'] ?? null)) {
            throw ValidationException::withMessages([
                'approval_pin' => ['Manager approval PIN is required for returns above 1000 SAR.'],
            ]);
        }
    }

    private function assertCashRefundAllowed(User $user): void
    {
        if ($user->role_id !== null && ! $user->hasPermission('returns.cash_refund')) {
            throw ValidationException::withMessages([
                'refund_method' => ['You do not have permission for cash refunds.'],
            ]);
        }
    }

    private function returnApprovalThreshold(User $user): int
    {
        if ($user->role_id === null) {
            return self::MANAGER_APPROVAL_HALALAS;
        }

        $user->loadMissing('role.limits');
        $limit = $user->role?->limits?->max_return_amount;

        if ($limit === null || (int) $limit <= 0) {
            return self::MANAGER_APPROVAL_HALALAS;
        }

        return (int) $limit;
    }

    /**
     * Issue a debit note that increases the amount owed on a sale invoice (rare undercharge correction).
     *
     * @param  array{
     *     lines: list<array{invoice_line_id: int, qty: int}>,
     *     reason?: string|null,
     *     note?: string|null
     * }  $data
     */
    public function createDebitNote(User $user, Invoice $invoice, array $data): Invoice
    {
        $invoice = $this->invoiceService->findForSubscriber($user, $invoice);
        $this->assertSaleInvoice($invoice);
        $this->accountingPeriodGuard->assertTodayOpen((int) $invoice->subscriber_id);

        $linesInput = array_values($data['lines']);
        if ($linesInput === []) {
            throw ValidationException::withMessages([
                'lines' => ['Select at least one line to debit.'],
            ]);
        }

        $reason = filled($data['reason'] ?? null)
            ? ReturnReason::from((string) $data['reason'])
            : ReturnReason::OrderError;
        $note = filled($data['note'] ?? null) ? (string) $data['note'] : null;

        return DB::transaction(function () use ($user, $invoice, $linesInput, $reason, $note): Invoice {
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $locked->load(['lines', 'branch', 'customer']);

            $gross = 0;
            $taxable = 0;
            $vat = 0;
            $total = 0;
            $built = [];

            foreach ($linesInput as $index => $row) {
                $line = $locked->lines->firstWhere('id', (int) $row['invoice_line_id']);
                if ($line === null) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.invoice_line_id" => ['Invoice line not found on this invoice.'],
                    ]);
                }

                $qty = (int) $row['qty'];
                if ($qty < 1) {
                    throw ValidationException::withMessages([
                        "lines.{$index}.qty" => ['Debit qty must be at least 1.'],
                    ]);
                }

                $unitTaxable = (int) round((int) $line->taxable / (int) $line->qty);
                $lineTaxable = $unitTaxable * $qty;
                $lineVat = (int) round($lineTaxable * (int) $line->vat_rate / 100);
                $lineTotal = $lineTaxable + $lineVat;
                $lineGross = (int) $line->unit_price * $qty;

                $gross += $lineGross;
                $taxable += $lineTaxable;
                $vat += $lineVat;
                $total += $lineTotal;

                $built[] = [
                    'line' => $line,
                    'qty' => $qty,
                    'taxable' => $lineTaxable,
                    'vat' => $lineVat,
                    'total' => $lineTotal,
                    'discount' => max(0, $lineGross - $lineTaxable),
                    'sort' => $index + 1,
                ];
            }

            $subscriber = $user->subscriber;
            if ($subscriber === null) {
                throw ValidationException::withMessages([
                    'subscriber' => ['Subscriber context is missing.'],
                ]);
            }

            $seq = $this->sequenceService->next($subscriber->id, $locked->branch_id, SequenceType::Debit);
            $number = $this->sequenceService->formatDebitNumber(
                $locked->branch_id,
                (string) $locked->branch->code,
                $seq,
            );

            $debit = Invoice::query()->create([
                'uuid' => (string) Str::uuid(),
                'subscriber_id' => $subscriber->id,
                'branch_id' => $locked->branch_id,
                'customer_id' => $locked->customer_id,
                'original_invoice_id' => $locked->id,
                'number' => $number,
                'type' => InvoiceType::Debit,
                'subtype' => $locked->subtype,
                'idempotency_key' => (string) Str::uuid(),
                'gross' => $gross,
                'discount' => max(0, $gross - $taxable),
                'taxable' => $taxable,
                'vat' => $vat,
                'total' => $total,
                'insurance_share' => 0,
                'paid' => 0,
                'payment_status' => InvoicePaymentStatus::Unpaid,
                'return_reason' => $reason->value,
                'return_note' => $note,
                'seller_snapshot' => $locked->seller_snapshot,
                'buyer_snapshot' => $locked->buyer_snapshot,
                'zatca_status' => ZatcaDocumentStatus::Pending,
                'issued_at' => now(),
                'cashier_id' => $user->id,
                'salesperson_id' => $locked->salesperson_id,
                'commission_rate' => $locked->commission_rate,
                'commission_amount' => $this->salesCommissionService->amountFor($taxable, $locked->commission_rate),
            ]);

            foreach ($built as $row) {
                /** @var InvoiceLine $source */
                $source = $row['line'];

                InvoiceLine::query()->create([
                    'invoice_id' => $debit->id,
                    'product_id' => $source->product_id,
                    'original_invoice_line_id' => $source->id,
                    'sku' => $source->sku,
                    'name' => $source->name,
                    'qty' => $row['qty'],
                    'unit_price' => $source->unit_price,
                    'discount' => $row['discount'],
                    'taxable' => $row['taxable'],
                    'vat_category' => $source->vat_category,
                    'vat_rate' => $source->vat_rate,
                    'vat' => $row['vat'],
                    'total' => $row['total'],
                    'sort' => $row['sort'],
                ]);
            }

            $this->journalPostingService->postDebitNote($debit, $user->id);

            return $debit->load(['lines', 'payments', 'customer', 'branch', 'originalInvoice', 'salesperson']);
        });
    }

    /**
     * Splits the refund over the payment methods it leaves from. "original" pays back what each method
     * collected and has not refunded yet; anything the recorded payments do not cover leaves from cash.
     *
     * @return array<string, int>
     */
    private function refundsByMethod(Invoice $sale, int $amount, string $refundMethod): array
    {
        $refunds = [];

        if ($refundMethod === 'original' && $amount > 0) {
            $refunded = Payment::query()
                ->whereHas('invoice', function ($query) use ($sale): void {
                    $query->where('original_invoice_id', $sale->id)
                        ->where('type', InvoiceType::Credit->value);
                })
                ->where('status', PaymentStatus::Captured->value)
                ->get()
                ->groupBy(fn (Payment $payment): string => $payment->method->value)
                ->map(fn ($payments): int => (int) $payments->sum('amount'));

            $collected = $sale->payments()
                ->where('status', PaymentStatus::Captured->value)
                ->where('method', '!=', PaymentMethod::Insurance->value)
                ->orderBy('id')
                ->get()
                ->groupBy(fn (Payment $payment): string => $payment->method->value)
                ->map(fn ($payments): int => (int) $payments->sum('amount'));

            foreach ($collected as $method => $total) {
                $share = min($amount, max(0, $total - (int) $refunded->get($method, 0)));

                if ($share > 0) {
                    $refunds[$method] = $share;
                    $amount -= $share;
                }
            }
        }

        if ($amount > 0) {
            $cash = PaymentMethod::Cash->value;
            $refunds[$cash] = ($refunds[$cash] ?? 0) + $amount;
        }

        return $refunds;
    }

    private function returnedQtyForLine(int $invoiceLineId): int
    {
        return (int) InvoiceLine::query()
            ->where('original_invoice_line_id', $invoiceLineId)
            ->whereHas('invoice', function ($query): void {
                $query->where('type', InvoiceType::Credit->value);
            })
            ->sum('qty');
    }

    private function alreadyRefundedToCustomer(Invoice $invoice): int
    {
        return (int) Payment::query()
            ->whereHas('invoice', function ($query) use ($invoice): void {
                $query->where('original_invoice_id', $invoice->id)
                    ->where('type', InvoiceType::Credit->value);
            })
            ->where('status', PaymentStatus::Captured->value)
            ->sum('amount');
    }

    private function assertSaleInvoice(Invoice $invoice): void
    {
        if ($invoice->type !== InvoiceType::Sale) {
            throw ValidationException::withMessages([
                'invoice' => ['Only sale invoices support credit/debit notes.'],
            ]);
        }
    }
}
