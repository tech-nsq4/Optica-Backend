<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\InvoiceSubtype;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\OrderStage;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Enums\Subscriber\SequenceType;
use App\Enums\Subscriber\StockMovementType;
use App\Enums\Subscriber\VatCategory;
use App\Enums\Subscriber\ZatcaDocumentStatus;
use App\Models\Shared\VatRate;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\InvoiceLine;
use App\Models\Subscriber\Lab;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\OrderEvent;
use App\Models\Subscriber\OrderItem;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        private SequenceService $sequenceService,
        private StockService $stockService,
        private AuditLogger $auditLogger,
        private FollowUpService $followUpService,
        private InsuranceClaimService $insuranceClaimService,
        private InsurancePreauthorizationService $insurancePreauthorizationService,
        private SalesCommissionService $salesCommissionService,
        private LensOptionService $lensOptionService,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Invoice
    {
        $subscriber = $this->subscriberOrFail($user);

        $idempotencyKey = (string) $data['idempotency_key'];

        $existing = Invoice::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing->load(['lines', 'payments', 'customer', 'branch', 'order.items', 'order.lab', 'salesperson']);
        }

        $this->accountingPeriodGuard->assertTodayOpen($subscriber->id);

        $branch = $this->branchForSubscriber($subscriber, (int) $data['branch_id']);
        $customer = $this->resolveCustomer($subscriber, $data['customer_id'] ?? null);
        $salesperson = $this->salesCommissionService->resolveSalesperson(
            $user,
            $branch->id,
            isset($data['salesperson_id']) ? (int) $data['salesperson_id'] : null,
        );

        $linesInput = array_values($data['lines']);
        $products = Product::query()
            ->with(['category', 'brand'])
            ->where('subscriber_id', $subscriber->id)
            ->whereIn('id', collect($linesInput)->pluck('product_id')->all())
            ->get()
            ->keyBy('id');

        if ($products->count() !== collect($linesInput)->pluck('product_id')->unique()->count()) {
            throw ValidationException::withMessages([
                'lines' => ['One or more products are invalid for this shop.'],
            ]);
        }

        $builtLines = [];
        $gross = 0;

        foreach ($linesInput as $index => $line) {
            $product = $products->get((int) $line['product_id']);
            if ($product === null || ! $product->is_active || $product->archived_at !== null) {
                throw ValidationException::withMessages([
                    "lines.{$index}.product_id" => ['The selected product is invalid.'],
                ]);
            }

            $qty = (int) $line['qty'];
            $unitPrice = (int) $product->price;
            $lineGross = $qty * $unitPrice;
            $gross += $lineGross;

            $builtLines[] = [
                'product' => $product,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'line_gross' => $lineGross,
                'sort' => $index + 1,
            ];
        }

        $discount = (int) ($data['discount'] ?? 0);
        $this->assertDiscountAllowed($user, $discount, $gross);

        $insuranceShare = (int) ($data['insurance_share'] ?? 0);
        $isBusiness = $customer?->is_business === true;

        if ($customer === null && $insuranceShare > 0) {
            throw ValidationException::withMessages([
                'insurance_share' => ['Walk-in cash sales cannot include insurance share.'],
            ]);
        }

        if ($isBusiness && $insuranceShare > 0) {
            throw ValidationException::withMessages([
                'insurance_share' => ['B2B customers cannot use insurance share.'],
            ]);
        }

        $allocated = $this->allocateDiscountAndVat($builtLines, $discount);
        $taxable = (int) collect($allocated)->sum('taxable');
        $vat = (int) collect($allocated)->sum('vat');
        $total = $taxable + $vat;

        if ($insuranceShare < 0 || $insuranceShare > $total) {
            throw ValidationException::withMessages([
                'insurance_share' => ['Insurance share cannot exceed invoice total.'],
            ]);
        }

        if ($customer !== null && $insuranceShare > 0) {
            if ($customer->currentInsurance === null || ! $customer->currentInsurance->isValid()) {
                throw ValidationException::withMessages([
                    'insurance_share' => ['Customer does not have a valid insurance policy.'],
                ]);
            }
            $remainingCap = $customer->remainingOpticalCap();
            if ($remainingCap !== null && $insuranceShare > $remainingCap) {
                throw ValidationException::withMessages([
                    'insurance_share' => ['Insurance share exceeds remaining optical cap ('.$remainingCap.' halalas).'],
                ]);
            }
        }

        $due = $total - $insuranceShare;
        $orderInput = is_array($data['order'] ?? null) ? $data['order'] : null;
        $hasLens = collect($allocated)->contains(
            fn (array $row): bool => ($row['product']->category?->slug ?? null) === 'lens',
        );

        if ($hasLens && $orderInput === null) {
            throw ValidationException::withMessages([
                'order' => ['A lab order is required when the cart includes medical lenses.'],
            ]);
        }

        if ($orderInput !== null && $customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => ['A customer is required for lab orders.'],
            ]);
        }

        $lab = null;
        $depositPct = 100;
        $amountDueNow = $due;

        if ($orderInput !== null) {
            $lab = Lab::query()
                ->where('subscriber_id', $subscriber->id)
                ->whereKey((int) $orderInput['lab_id'])
                ->where('is_active', true)
                ->first();

            if ($lab === null) {
                throw ValidationException::withMessages([
                    'order.lab_id' => ['The selected lab is invalid.'],
                ]);
            }

            $lensType = $this->lensOptionService->activeLensType(
                $subscriber,
                filled($orderInput['lens_type_id'] ?? null) ? (int) $orderInput['lens_type_id'] : null,
            );
            $coatings = $this->lensOptionService->activeCoatingsSnapshot($subscriber, (array) ($orderInput['coating_ids'] ?? []));
            $orderInput['lens_type_id'] = $lensType?->id;
            $orderInput['lens_type'] = $lensType?->name;
            $orderInput['coatings'] = $coatings === [] ? null : $coatings;

            $depositPct = (int) $orderInput['deposit_pct'];
            $amountDueNow = $depositPct === 100
                ? $due
                : (int) ceil($due * $depositPct / 100);
        }

        $paymentsInput = array_values($data['payments'] ?? []);
        $this->assertPaymentsCoverDue($paymentsInput, $amountDueNow);

        return DB::transaction(function () use (
            $user,
            $subscriber,
            $branch,
            $customer,
            $idempotencyKey,
            $allocated,
            $gross,
            $discount,
            $taxable,
            $vat,
            $total,
            $insuranceShare,
            $due,
            $paymentsInput,
            $isBusiness,
            $orderInput,
            $lab,
            $data,
            $salesperson,
        ): Invoice {
            $again = Invoice::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($again !== null) {
                return $again->load(['lines', 'payments', 'customer', 'branch', 'order.items', 'order.lab', 'salesperson']);
            }

            $prescriptionId = array_key_exists('prescription_id', $data) && $data['prescription_id'] !== null
                ? (int) $data['prescription_id']
                : (
                    is_array($orderInput) && array_key_exists('prescription_id', $orderInput) && $orderInput['prescription_id'] !== null
                        ? (int) $orderInput['prescription_id']
                        : null
                );

            $preauth = $insuranceShare > 0
                ? $this->insurancePreauthorizationService->lockForSale(
                    $customer,
                    $branch->id,
                    $prescriptionId,
                    isset($data['preauth_id']) ? (int) $data['preauth_id'] : null,
                    $insuranceShare,
                )
                : null;

            $seq = $this->sequenceService->next($subscriber->id, $branch->id, SequenceType::Invoice);
            $number = $this->sequenceService->formatInvoiceNumber($branch->id, (string) $branch->code, $seq);

            $invoice = Invoice::query()->create([
                'uuid' => (string) Str::uuid(),
                'subscriber_id' => $subscriber->id,
                'branch_id' => $branch->id,
                'customer_id' => $customer?->id,
                'number' => $number,
                'type' => InvoiceType::Sale,
                'subtype' => $isBusiness ? InvoiceSubtype::Standard : InvoiceSubtype::Simplified,
                'idempotency_key' => $idempotencyKey,
                'gross' => $gross,
                'discount' => $discount,
                'taxable' => $taxable,
                'vat' => $vat,
                'total' => $total,
                'insurance_share' => $insuranceShare,
                'paid' => 0,
                'payment_status' => InvoicePaymentStatus::Unpaid,
                'seller_snapshot' => [
                    'name' => $subscriber->name,
                    'vat_number' => $subscriber->vat_number,
                    'branch_code' => $branch->code,
                    'branch_name' => $branch->name,
                ],
                'buyer_snapshot' => $customer === null ? null : [
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                    'vat_number' => $customer->vat_number,
                    'is_business' => $customer->is_business,
                ],
                'zatca_status' => ZatcaDocumentStatus::Pending,
                'issued_at' => now(),
                'cashier_id' => $user->id,
                'salesperson_id' => $salesperson->id,
                'commission_rate' => $salesperson->commission_rate ?? 0,
                'commission_amount' => $this->salesCommissionService->amountFor($taxable, $salesperson->commission_rate),
            ]);

            foreach ($allocated as $row) {
                /** @var Product $product */
                $product = $row['product'];
                $unitCost = $this->snapshotUnitCost($product, $branch->id);

                InvoiceLine::query()->create([
                    'invoice_id' => $invoice->id,
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'qty' => $row['qty'],
                    'unit_price' => $row['unit_price'],
                    'unit_cost' => $unitCost,
                    'discount' => $row['discount'],
                    'taxable' => $row['taxable'],
                    'vat_category' => $product->vat_category,
                    'vat_rate' => $row['vat_rate'],
                    'vat' => $row['vat'],
                    'total' => $row['total'],
                    'sort' => $row['sort'],
                ]);

                if ($product->track_stock) {
                    $this->stockService->move(
                        product: $product,
                        branchId: $branch->id,
                        qtyDelta: -1 * (int) $row['qty'],
                        type: StockMovementType::Sale,
                        userId: $user->id,
                        unitCost: $unitCost ?? $product->cost,
                        referenceType: 'invoice',
                        referenceId: $invoice->id,
                    );
                }
            }

            $captured = 0;
            $hasPendingCustomerPayment = false;

            foreach ($paymentsInput as $payment) {
                $method = PaymentMethod::from((string) $payment['method']);
                $amount = (int) $payment['amount'];
                $status = $method === PaymentMethod::Transfer && (($payment['status'] ?? null) === PaymentStatus::Pending->value)
                    ? PaymentStatus::Pending
                    : PaymentStatus::Captured;

                if ($status === PaymentStatus::Captured) {
                    $captured += $amount;
                } else {
                    $hasPendingCustomerPayment = true;
                }

                Payment::query()->create([
                    'subscriber_id' => $subscriber->id,
                    'invoice_id' => $invoice->id,
                    'method' => $method,
                    'amount' => $amount,
                    'reference' => $payment['reference'] ?? null,
                    'status' => $status,
                    'meta' => $payment['meta'] ?? null,
                    'user_id' => $user->id,
                ]);
            }

            if ($insuranceShare > 0) {
                Payment::query()->create([
                    'subscriber_id' => $subscriber->id,
                    'invoice_id' => $invoice->id,
                    'method' => PaymentMethod::Insurance,
                    'amount' => $insuranceShare,
                    'reference' => null,
                    'status' => PaymentStatus::Pending,
                    'meta' => null,
                    'user_id' => $user->id,
                ]);
            }

            $paymentStatus = match (true) {
                $captured >= $due && ! $hasPendingCustomerPayment => InvoicePaymentStatus::Paid,
                $captured > 0 || $hasPendingCustomerPayment => InvoicePaymentStatus::Partial,
                default => InvoicePaymentStatus::Unpaid,
            };

            $invoice->forceFill([
                'paid' => $captured,
                'payment_status' => $paymentStatus,
            ])->save();

            if ($customer !== null) {
                $customer->forceFill([
                    'last_branch_id' => $branch->id,
                    'total_purchases' => (int) $customer->total_purchases + $total,
                ])->save();
            }

            if ($orderInput !== null && $lab !== null && $customer !== null) {
                $this->createLabOrderFromSale(
                    user: $user,
                    subscriber: $subscriber,
                    branch: $branch,
                    customer: $customer,
                    invoice: $invoice,
                    lab: $lab,
                    orderInput: $orderInput,
                    allocated: $allocated,
                    total: $total,
                    deposit: $captured,
                    insuranceShare: $insuranceShare,
                );
            }

            if ($prescriptionId !== null) {
                $this->followUpService->markSoldForPrescription($user, $prescriptionId, $invoice);
            }

            if ($insuranceShare > 0) {
                $this->insuranceClaimService->createDraftFromInvoice($user, $invoice, $preauth);
            }

            $this->journalPostingService->postSale($invoice, $user->id);

            $invoice = $invoice->load(['lines', 'payments', 'customer', 'branch', 'order.items', 'order.lab', 'claims', 'salesperson']);

            $this->auditLogger->record($user, 'sale.created', $invoice, null, [
                'number' => $invoice->number,
                'total' => (int) $invoice->total,
                'discount' => (int) $invoice->discount,
            ]);

            return $invoice;
        });
    }

    private function assertDiscountAllowed(User $user, int $discount, int $gross): void
    {
        if ($discount < 0) {
            throw ValidationException::withMessages([
                'discount' => ['Discount cannot be negative.'],
            ]);
        }

        if ($discount === 0) {
            return;
        }

        if ($user->role_id !== null && ! $user->hasPermission('sales.discount')) {
            throw ValidationException::withMessages([
                'discount' => ['You do not have permission to apply discounts.'],
            ]);
        }

        $limitPct = $this->maxDiscountPctFor($user);
        $maxDiscount = (int) floor($gross * ($limitPct / 100));

        if ($discount <= $maxDiscount) {
            return;
        }

        if ($user->role_id !== null && $user->hasPermission('sales.discount_override')) {
            return;
        }

        throw ValidationException::withMessages([
            'discount' => ["Discount cannot exceed {$limitPct}% of subtotal ({$maxDiscount} halalas)."],
        ]);
    }

    private function maxDiscountPctFor(User $user): int
    {
        if ($user->role_id === null) {
            return 10;
        }

        $user->loadMissing('role.limits');
        $limit = $user->role?->limits?->max_discount_pct;

        if ($limit === null) {
            return 10;
        }

        return max(0, (int) $limit);
    }

    /**
     * @param  array<string, mixed>  $orderInput
     * @param  list<array{product: Product, qty: int, unit_price: int, discount: int, taxable: int, vat_rate: int, vat: int, total: int, sort: int}>  $allocated
     */
    private function createLabOrderFromSale(
        User $user,
        Subscriber $subscriber,
        Branch $branch,
        Customer $customer,
        Invoice $invoice,
        Lab $lab,
        array $orderInput,
        array $allocated,
        int $total,
        int $deposit,
        int $insuranceShare,
    ): Order {
        $number = $this->sequenceService->nextSubscriberNumber($subscriber->id, SequenceType::Order, $this->sequenceService->formatOrderNumber(...), Order::class);

        $prescriptionSnapshot = $orderInput['prescription_snapshot'] ?? null;

        if ($prescriptionSnapshot === null && filled($orderInput['prescription_id'] ?? null)) {
            $prescriptionSnapshot = Prescription::query()
                ->with('examiner')
                ->where('subscriber_id', $subscriber->id)
                ->where('customer_id', $customer->id)
                ->whereKey((int) $orderInput['prescription_id'])
                ->first()
                ?->snapshot();
        }

        $order = Order::query()->create([
            'subscriber_id' => $subscriber->id,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'invoice_id' => $invoice->id,
            'lab_id' => $lab->id,
            'prescription_id' => filled($orderInput['prescription_id'] ?? null)
                ? (int) $orderInput['prescription_id']
                : null,
            'number' => $number,
            'lab_ref' => $orderInput['lab_ref'] ?? null,
            'prescription_snapshot' => $prescriptionSnapshot,
            'seg_height' => $orderInput['seg_height'] ?? null,
            'lens_type_id' => $orderInput['lens_type_id'] ?? null,
            'lens_type' => $orderInput['lens_type'] ?? null,
            'coatings' => $orderInput['coatings'] ?? null,
            'tint' => filled($orderInput['tint'] ?? null) ? trim((string) $orderInput['tint']) : null,
            'pd_right' => $orderInput['pd_right'] ?? null,
            'pd_left' => $orderInput['pd_left'] ?? null,
            'seg_height_right' => $orderInput['seg_height_right'] ?? null,
            'seg_height_left' => $orderInput['seg_height_left'] ?? null,
            'frame_source' => $orderInput['frame_source'] ?? null,
            'lab_note' => $orderInput['lab_note'] ?? null,
            'stage' => OrderStage::New,
            'due_at' => $orderInput['due_at'],
            'total' => $total,
            'deposit' => $deposit,
            'insurance_share' => $insuranceShare,
            'notified_at' => null,
            'delivered_at' => null,
            'cashier_id' => $user->id,
        ]);

        foreach ($allocated as $index => $row) {
            /** @var Product $product */
            $product = $row['product'];

            OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'brand_name' => $product->brand?->name,
                'category_slug' => $product->category?->slug,
                'qty' => $row['qty'],
                'unit_price' => $row['unit_price'],
                'sort' => $index,
            ]);
        }

        OrderEvent::query()->create([
            'order_id' => $order->id,
            'stage' => OrderStage::New,
            'user_id' => $user->id,
            'note' => 'created from POS · deposit '.$deposit,
        ]);

        return $order;
    }

    /**
     * @param  list<array{product: Product, qty: int, unit_price: int, line_gross: int, sort: int}>  $builtLines
     * @return list<array{product: Product, qty: int, unit_price: int, discount: int, taxable: int, vat_rate: int, vat: int, total: int, sort: int}>
     */
    private function allocateDiscountAndVat(array $builtLines, int $discount): array
    {
        $gross = (int) collect($builtLines)->sum('line_gross');
        $remainingDiscount = $discount;
        $count = count($builtLines);
        $result = [];

        foreach ($builtLines as $index => $row) {
            $lineGross = $row['line_gross'];
            if ($index === $count - 1) {
                $lineDiscount = $remainingDiscount;
            } else {
                $lineDiscount = $gross > 0 ? (int) floor($discount * ($lineGross / $gross)) : 0;
                $remainingDiscount -= $lineDiscount;
            }

            $taxable = max($lineGross - $lineDiscount, 0);
            $vatRate = $this->vatRateFor($row['product']->vat_category);
            $vatAmount = (int) round($taxable * $vatRate / 100);

            $result[] = [
                'product' => $row['product'],
                'qty' => $row['qty'],
                'unit_price' => $row['unit_price'],
                'discount' => $lineDiscount,
                'taxable' => $taxable,
                'vat_rate' => $vatRate,
                'vat' => $vatAmount,
                'total' => $taxable + $vatAmount,
                'sort' => $row['sort'],
            ];
        }

        return $result;
    }

    private function vatRateFor(VatCategory $category): int
    {
        if ($category === VatCategory::Zero || $category === VatCategory::Exempt) {
            return 0;
        }

        $rate = VatRate::query()->effectiveOn()->value('rate');

        return $rate !== null ? (int) round((float) $rate) : 15;
    }

    /**
     * @param  list<array<string, mixed>>  $payments
     */
    private function assertPaymentsCoverDue(array $payments, int $due): void
    {
        if ($payments === []) {
            throw ValidationException::withMessages([
                'payments' => ['At least one payment is required.'],
            ]);
        }

        $sum = 0;

        foreach ($payments as $index => $payment) {
            $method = (string) ($payment['method'] ?? '');
            $amount = (int) ($payment['amount'] ?? 0);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    "payments.{$index}.amount" => ['Payment amount must be greater than zero.'],
                ]);
            }

            if (in_array($method, [PaymentMethod::Mada->value, PaymentMethod::Card->value], true)) {
                $reference = (string) ($payment['reference'] ?? '');
                if (strlen($reference) < 6) {
                    throw ValidationException::withMessages([
                        "payments.{$index}.reference" => ['Card/mada reference must be at least 6 characters.'],
                    ]);
                }
            }

            if ($method === PaymentMethod::Transfer->value) {
                $reference = (string) ($payment['reference'] ?? '');
                if ($reference === '') {
                    throw ValidationException::withMessages([
                        "payments.{$index}.reference" => ['Transfer reference is required.'],
                    ]);
                }
            }

            if (in_array($method, [PaymentMethod::Tamara->value, PaymentMethod::Tabby->value], true)
                && trim((string) ($payment['reference'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    "payments.{$index}.reference" => ['The installment order number is required.'],
                ]);
            }

            if ($method === PaymentMethod::Insurance->value) {
                throw ValidationException::withMessages([
                    "payments.{$index}.method" => ['Use insurance_share instead of an insurance payment line.'],
                ]);
            }

            $sum += $amount;
        }

        if ($sum !== $due) {
            throw ValidationException::withMessages([
                'payments' => ["Payments must total the amount due ({$due} halalas)."],
            ]);
        }
    }

    private function resolveCustomer(Subscriber $subscriber, mixed $customerId): ?Customer
    {
        if ($customerId === null || $customerId === '') {
            return null;
        }

        $customer = Customer::query()
            ->with('currentInsurance')
            ->where('subscriber_id', $subscriber->id)
            ->whereKey((int) $customerId)
            ->active()
            ->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => ['The selected customer is invalid.'],
            ]);
        }

        return $customer;
    }

    private function branchForSubscriber(Subscriber $subscriber, int $branchId): Branch
    {
        $branch = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($branchId)
            ->where('is_active', true)
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch_id' => ['The selected branch is invalid.'],
            ]);
        }

        return $branch;
    }

    private function snapshotUnitCost(Product $product, int $branchId): ?int
    {
        if (! $product->track_stock) {
            return $product->cost !== null ? (int) $product->cost : null;
        }

        $avgCost = Stock::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $product->id)
            ->value('avg_cost');

        if ($avgCost !== null && (int) $avgCost > 0) {
            return (int) $avgCost;
        }

        return $product->cost !== null && (int) $product->cost > 0
            ? (int) $product->cost
            : null;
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
