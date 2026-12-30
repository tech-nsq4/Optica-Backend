<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\OrderStage;
use App\Enums\Subscriber\PaymentMethod;
use App\Enums\Subscriber\PaymentStatus;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\OrderEvent;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private CustomerMessagingService $messagingService,
        private JournalPostingService $journalPostingService,
        private AccountingPeriodGuard $accountingPeriodGuard,
    ) {}

    /**
     * @param  array{q?: string|null, lab_id?: int|null, late?: bool|null, branch_id?: int|null}  $filters
     * @return array{
     *     columns: array<string, list<Order>>,
     *     counts: array<string, int>,
     *     late_count: int,
     *     due_today_count: int
     * }
     */
    public function board(User $user, array $filters = []): array
    {
        $subscriber = $this->subscriberOrFail($user);

        $base = Order::query()
            ->with(['customer', 'lab', 'items', 'cashier'])
            ->where('subscriber_id', $subscriber->id)
            ->where('stage', '!=', OrderStage::Cancelled->value);

        $this->applyFilters($base, $filters);

        $branchIds = $user->scopedBranchIds(filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null);
        if ($branchIds !== null) {
            $base->whereIn('branch_id', $branchIds);
        }

        $active = (clone $base)
            ->whereIn('stage', [
                OrderStage::New->value,
                OrderStage::Lab->value,
                OrderStage::Qc->value,
                OrderStage::Ready->value,
            ])
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        $deliveredQuery = (clone $base)
            ->where('stage', OrderStage::Delivered->value)
            ->orderByDesc('delivered_at')
            ->orderByDesc('id');

        if (! filled($filters['customer_id'] ?? null)) {
            $deliveredQuery->where('delivered_at', '>=', now()->subDays(7));
        }

        $delivered = $deliveredQuery->get();

        $columns = [];
        foreach (OrderStage::boardStages() as $stage) {
            $columns[$stage->value] = [];
        }

        foreach ($active as $order) {
            $columns[$order->stage->value][] = $order;
        }

        $columns[OrderStage::Delivered->value] = $delivered->all();

        $lateCount = $active->filter(fn (Order $order): bool => $order->isLate())->count();
        $dueTodayCount = $active
            ->filter(fn (Order $order): bool => $order->due_at !== null
                && $order->due_at->isToday()
                && $order->stage->isBeforeReady())
            ->count();

        return [
            'columns' => $columns,
            'counts' => [
                OrderStage::New->value => count($columns[OrderStage::New->value]),
                OrderStage::Lab->value => count($columns[OrderStage::Lab->value]),
                OrderStage::Qc->value => count($columns[OrderStage::Qc->value]),
                OrderStage::Ready->value => count($columns[OrderStage::Ready->value]),
                OrderStage::Delivered->value => count($columns[OrderStage::Delivered->value]),
            ],
            'late_count' => $lateCount,
            'due_today_count' => $dueTodayCount,
        ];
    }

    public function findForSubscriber(User $user, Order $order): Order
    {
        $this->assertOwns($user, $order);

        return $order->load([
            'customer.currentInsurance.insurer',
            'lab',
            'invoice',
            'branch',
            'items',
            'events.user',
            'cashier',
            'prescription.examiner',
        ]);
    }

    /**
     * @param  array{stage: string, note?: string|null, due_at?: string|null}  $data
     */
    public function updateStage(User $user, Order $order, array $data): Order
    {
        $this->assertOwns($user, $order);

        $to = OrderStage::from((string) $data['stage']);
        $note = filled($data['note'] ?? null) ? (string) $data['note'] : null;

        return DB::transaction(function () use ($user, $order, $to, $note, $data): Order {
            $order = $this->lockOrder($order);

            $this->assertTransitionAllowed($order->stage, $to, $note);

            if ($to === OrderStage::Delivered && $order->balanceDue() > 0) {
                throw ValidationException::withMessages([
                    'stage' => ['Collect the remaining balance before marking the order as delivered.'],
                ]);
            }

            $order->stage = $to;

            if (array_key_exists('due_at', $data) && filled($data['due_at'])) {
                $order->due_at = $data['due_at'];
            }

            if ($to === OrderStage::Delivered) {
                $order->delivered_at = now();
            }

            if ($to === OrderStage::Ready && $order->notified_at === null) {
                // Auto-notify stub: mark as notified when moving to ready.
                $order->notified_at = now();
            }

            $order->save();

            OrderEvent::query()->create([
                'order_id' => $order->id,
                'stage' => $to,
                'user_id' => $user->id,
                'note' => $note,
            ]);

            return $this->findForSubscriber($user, $order->fresh());
        });
    }

    /**
     * A written message goes out as is at any stage; without one the shop's "order ready" template is used.
     */
    public function notify(User $user, Order $order, ?string $message = null): Order
    {
        $this->assertOwns($user, $order);

        $hasMessage = filled($message);

        if (! $hasMessage && $order->stage !== OrderStage::Ready) {
            throw ValidationException::withMessages([
                'stage' => ['Only ready orders can notify the customer.'],
            ]);
        }

        $result = $hasMessage
            ? $this->messagingService->sendOrderMessage($order, trim((string) $message))
            : $this->messagingService->notifyOrderReady($order);

        if ($order->stage === OrderStage::Ready) {
            $order->forceFill(['notified_at' => now()])->save();
        }

        OrderEvent::query()->create([
            'order_id' => $order->id,
            'stage' => $order->stage,
            'user_id' => $user->id,
            'note' => ($hasMessage ? 'message sent via ' : 'order_ready notified via ').$result['channel'],
        ]);

        return $this->findForSubscriber($user, $order->fresh());
    }

    /**
     * @param  array{
     *     payments: list<array<string, mixed>>,
     *     customer_checked?: bool|null,
     *     note?: string|null
     * }  $data
     */
    public function deliver(User $user, Order $order, array $data): Order
    {
        $this->assertOwns($user, $order);

        $paymentsInput = array_values($data['payments'] ?? []);

        return DB::transaction(function () use ($user, $order, $data, $paymentsInput): Order {
            $order = $this->lockOrder($order);

            if ($order->stage !== OrderStage::Ready) {
                throw ValidationException::withMessages([
                    'stage' => ['Only ready orders can be delivered.'],
                ]);
            }

            $balanceDue = $order->balanceDue();

            if ($balanceDue > 0 && $paymentsInput === []) {
                throw ValidationException::withMessages([
                    'payments' => ['Payments are required to collect the remaining balance.'],
                ]);
            }

            if ($balanceDue === 0 && $paymentsInput !== []) {
                throw ValidationException::withMessages([
                    'payments' => ['No remaining balance to collect.'],
                ]);
            }

            $captured = $this->assertDeliveryPayments($paymentsInput, $balanceDue);

            if ($paymentsInput !== []) {
                $this->accountingPeriodGuard->assertTodayOpen((int) $order->subscriber_id);
            }

            $invoice = null;

            if ($order->invoice_id !== null) {
                $invoice = Invoice::query()
                    ->where('subscriber_id', $order->subscriber_id)
                    ->whereKey($order->invoice_id)
                    ->lockForUpdate()
                    ->first();

                if ($invoice === null) {
                    throw ValidationException::withMessages([
                        'invoice' => ['The linked invoice was not found.'],
                    ]);
                }
            } elseif ($balanceDue > 0) {
                throw ValidationException::withMessages([
                    'invoice' => ['A linked invoice is required to collect the remaining balance.'],
                ]);
            }

            if ($invoice !== null && $captured > 0) {
                $payments = [];

                foreach ($paymentsInput as $payment) {
                    $method = PaymentMethod::from((string) $payment['method']);
                    $amount = (int) $payment['amount'];
                    $status = $method === PaymentMethod::Transfer
                        && (($payment['status'] ?? null) === PaymentStatus::Pending->value)
                        ? PaymentStatus::Pending
                        : PaymentStatus::Captured;

                    $payments[] = Payment::query()->create([
                        'subscriber_id' => $order->subscriber_id,
                        'invoice_id' => $invoice->id,
                        'method' => $method,
                        'amount' => $amount,
                        'reference' => $payment['reference'] ?? null,
                        'status' => $status,
                        'meta' => $payment['meta'] ?? null,
                        'user_id' => $user->id,
                    ]);
                }

                $newPaid = (int) $invoice->paid + $captured;
                $invoiceDue = max(0, (int) $invoice->total - (int) $invoice->insurance_share);
                $invoice->forceFill([
                    'paid' => $newPaid,
                    'payment_status' => $newPaid >= $invoiceDue
                        ? InvoicePaymentStatus::Paid
                        : ($newPaid > 0 ? InvoicePaymentStatus::Partial : InvoicePaymentStatus::Unpaid),
                ])->save();

                $this->journalPostingService->postCustomerCollection(
                    subscriberId: (int) $order->subscriber_id,
                    branchId: (int) $invoice->branch_id,
                    sourceType: AutoJournalService::SOURCE_ORDER_DELIVERY,
                    sourceId: (int) $order->id,
                    notes: 'تحصيل باقي الطلب '.$order->number.' عند التسليم',
                    payments: $payments,
                    userId: $user->id,
                );
            }

            $order->forceFill([
                'deposit' => (int) $order->deposit + $captured,
                'stage' => OrderStage::Delivered,
                'delivered_at' => now(),
            ])->save();

            $note = filled($data['note'] ?? null)
                ? (string) $data['note']
                : ($captured > 0
                    ? 'delivered · collected '.$captured
                    : 'delivered');

            if (($data['customer_checked'] ?? false) === true) {
                $note .= ' · customer checked fit';
            }

            OrderEvent::query()->create([
                'order_id' => $order->id,
                'stage' => OrderStage::Delivered,
                'user_id' => $user->id,
                'note' => $note,
            ]);

            return $this->findForSubscriber($user, $order->fresh());
        });
    }

    /**
     * @param  list<array<string, mixed>>  $payments
     */
    private function assertDeliveryPayments(array $payments, int $due): int
    {
        if ($due === 0) {
            return 0;
        }

        $total = 0;

        foreach ($payments as $index => $payment) {
            $amount = (int) ($payment['amount'] ?? 0);
            $method = (string) ($payment['method'] ?? '');

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    "payments.{$index}.amount" => ['Payment amount must be greater than zero.'],
                ]);
            }

            if (in_array($method, [PaymentMethod::Mada->value, PaymentMethod::Card->value], true)) {
                $reference = trim((string) ($payment['reference'] ?? ''));
                if (strlen($reference) < 6) {
                    throw ValidationException::withMessages([
                        "payments.{$index}.reference" => ['Card/mada reference must be at least 6 characters.'],
                    ]);
                }
            }

            if ($method === PaymentMethod::Transfer->value) {
                $reference = trim((string) ($payment['reference'] ?? ''));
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

            $status = $payment['status'] ?? PaymentStatus::Captured->value;
            if ($status === PaymentStatus::Captured->value || $status === null) {
                $total += $amount;
            }
        }

        if ($total !== $due) {
            throw ValidationException::withMessages([
                'payments' => ["Payments must total the remaining balance ({$due} halalas)."],
            ]);
        }

        return $total;
    }

    /**
     * @param  Builder<Order>  $query
     * @param  array{q?: string|null, lab_id?: int|null, late?: bool|null, branch_id?: int|null}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function (Builder $builder) use ($q): void {
                $builder->where('number', 'like', '%'.$q.'%')
                    ->orWhereHas('customer', function (Builder $customerQuery) use ($q): void {
                        $customerQuery->where('name', 'like', '%'.$q.'%')
                            ->orWhere('phone', 'like', '%'.$q.'%');
                    });
            });
        }

        if (filled($filters['lab_id'] ?? null)) {
            $query->where('lab_id', (int) $filters['lab_id']);
        }

        if (filled($filters['branch_id'] ?? null)) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        if (filled($filters['customer_id'] ?? null)) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }

        if (($filters['late'] ?? false) === true) {
            $query->whereDate('due_at', '<', now(BusinessTime::TIMEZONE)->toDateString())
                ->whereIn('stage', [
                    OrderStage::New->value,
                    OrderStage::Lab->value,
                    OrderStage::Qc->value,
                ]);
        }
    }

    private function assertTransitionAllowed(OrderStage $from, OrderStage $to, ?string $note): void
    {
        if ($from === $to) {
            throw ValidationException::withMessages([
                'stage' => ['The order is already in this stage.'],
            ]);
        }

        if ($from === OrderStage::Cancelled || $to === OrderStage::Cancelled) {
            throw ValidationException::withMessages([
                'stage' => ['Cancelled orders cannot be moved on the board.'],
            ]);
        }

        $forward = [
            OrderStage::New->value => OrderStage::Lab,
            OrderStage::Lab->value => OrderStage::Qc,
            OrderStage::Qc->value => OrderStage::Ready,
            OrderStage::Ready->value => OrderStage::Delivered,
        ];

        $allowed = $forward[$from->value] ?? null;

        if ($allowed === $to) {
            return;
        }

        // Only backward jump allowed: qc → lab with required reason.
        if ($from === OrderStage::Qc && $to === OrderStage::Lab) {
            if ($note === null || trim($note) === '') {
                throw ValidationException::withMessages([
                    'note' => ['A reason is required when sending the order back to the lab.'],
                ]);
            }

            return;
        }

        throw ValidationException::withMessages([
            'stage' => ['This stage transition is not allowed.'],
        ]);
    }

    /**
     * Re-reads the order under a lock, so a second click waits and then sees the stage the first one left.
     */
    private function lockOrder(Order $order): Order
    {
        return Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function assertOwns(User $user, Order $order): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $order->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }

        if (! $user->canSeeBranch((int) $order->branch_id)) {
            abort(404);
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
