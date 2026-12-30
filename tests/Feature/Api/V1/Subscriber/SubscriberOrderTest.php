<?php

use App\Enums\Subscriber\InvoicePaymentStatus;
use App\Enums\Subscriber\OrderStage;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Lab;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\OrderEvent;
use App\Models\Subscriber\OrderItem;
use App\Models\Subscriber\Payment;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, branch: Branch, lab: Lab, customer: Customer}
 */
function orderContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $lab = Lab::factory()->forSubscriber($subscriber)->create(['name' => 'معمل إيسيلور']);
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'branch', 'lab', 'customer');
}

function makeOrder(array $context, array $overrides = []): Order
{
    $order = Order::factory()->create(array_merge([
        'subscriber_id' => $context['user']->subscriber_id,
        'branch_id' => $context['branch']->id,
        'customer_id' => $context['customer']->id,
        'lab_id' => $context['lab']->id,
        'cashier_id' => $context['user']->id,
        'number' => 'J-1045',
        'stage' => OrderStage::New,
        'due_at' => now()->addDays(2)->toDateString(),
        'total' => 272500,
        'deposit' => 140000,
        'insurance_share' => 0,
    ], $overrides));

    OrderItem::factory()->create([
        'order_id' => $order->id,
        'name' => 'Lindberg تيتانيوم',
        'brand_name' => 'Lindberg',
        'category_slug' => 'frame',
        'sku' => 'FR-LB9612',
        'unit_price' => 150000,
        'sort' => 0,
    ]);

    OrderEvent::factory()->create([
        'order_id' => $order->id,
        'stage' => OrderStage::New,
        'user_id' => $context['user']->id,
        'note' => 'created',
    ]);

    return $order->fresh(['items', 'customer', 'lab']);
}

it('lists active labs for the shop filter', function () {
    $ctx = orderContext();
    Lab::factory()->create(['name' => 'Other Shop Lab']);

    $this->getJson('/api/v1/subscriber/labs?active_only=true')
        ->assertOk()
        ->assertJsonCount(2, 'data.labs')
        ->assertJsonFragment(['name' => 'معمل إيسيلور'])
        ->assertJsonFragment(['name' => 'المعمل الداخلي']);
});

it('returns the orders board grouped by stage', function () {
    $ctx = orderContext();
    makeOrder($ctx, ['number' => 'J-1001', 'stage' => OrderStage::New]);
    makeOrder($ctx, [
        'number' => 'J-1002',
        'stage' => OrderStage::Lab,
        'due_at' => now()->subDay()->toDateString(),
    ]);
    makeOrder($ctx, [
        'number' => 'J-1003',
        'stage' => OrderStage::Delivered,
        'delivered_at' => now()->subDays(2),
    ]);
    makeOrder($ctx, [
        'number' => 'J-0999',
        'stage' => OrderStage::Delivered,
        'delivered_at' => now()->subDays(10),
    ]);

    $other = Subscriber::factory()->active()->create();
    Order::factory()->create([
        'subscriber_id' => $other->id,
        'branch_id' => Branch::factory()->create(['subscriber_id' => $other->id])->id,
        'customer_id' => Customer::factory()->create(['subscriber_id' => $other->id])->id,
        'number' => 'J-OTHER',
    ]);

    $this->getJson('/api/v1/subscriber/orders?view=board')
        ->assertOk()
        ->assertJsonPath('meta.late_count', 1)
        ->assertJsonPath('data.columns.new.count', 1)
        ->assertJsonPath('data.columns.lab.count', 1)
        ->assertJsonPath('data.columns.delivered.count', 1)
        ->assertJsonPath('data.columns.lab.orders.0.number', 'J-1002')
        ->assertJsonPath('data.columns.lab.orders.0.is_late', true)
        ->assertJsonPath('data.columns.lab.orders.0.balance_due', 132500);
});

it('filters the board by late and search', function () {
    $ctx = orderContext();
    makeOrder($ctx, [
        'number' => 'J-2001',
        'stage' => OrderStage::Qc,
        'due_at' => now()->subDays(2)->toDateString(),
    ]);
    makeOrder($ctx, [
        'number' => 'J-2002',
        'stage' => OrderStage::New,
        'due_at' => now()->addDays(3)->toDateString(),
    ]);

    $this->getJson('/api/v1/subscriber/orders?late=1')
        ->assertOk()
        ->assertJsonPath('data.columns.qc.count', 1)
        ->assertJsonPath('data.columns.new.count', 0);

    $this->getJson('/api/v1/subscriber/orders?q=سارة')
        ->assertOk()
        ->assertJsonPath('data.columns.qc.count', 1)
        ->assertJsonPath('data.columns.new.count', 1);
});

it('shows order details with events and actions', function () {
    $ctx = orderContext();
    $order = makeOrder($ctx, ['stage' => OrderStage::Qc, 'number' => 'J-1045']);

    $this->getJson('/api/v1/subscriber/orders/'.$order->id)
        ->assertOk()
        ->assertJsonPath('data.order.number', 'J-1045')
        ->assertJsonPath('data.order.stage', 'qc')
        ->assertJsonPath('data.order.customer.name', 'سارة العتيبي')
        ->assertJsonPath('data.order.actions.can_return_to_lab', true)
        ->assertJsonPath('data.order.actions.next_stage', 'ready')
        ->assertJsonPath('data.order.actions.can_deliver', false)
        ->assertJsonCount(1, 'data.order.items')
        ->assertJsonCount(1, 'data.order.events');
});

it('advances order stages and records events', function () {
    $ctx = orderContext();
    $order = makeOrder($ctx, ['stage' => OrderStage::New, 'number' => 'J-3001']);

    $this->patchJson('/api/v1/subscriber/orders/'.$order->id.'/stage', [
        'stage' => 'lab',
        'note' => 'أُرسل لإيسيلور',
    ])
        ->assertOk()
        ->assertJsonPath('data.order.stage', 'lab');

    expect(OrderEvent::query()->where('order_id', $order->id)->count())->toBe(2);
});

it('allows qc back to lab only with a reason', function () {
    $ctx = orderContext();
    $order = makeOrder($ctx, ['stage' => OrderStage::Qc, 'number' => 'J-3002']);

    $this->patchJson('/api/v1/subscriber/orders/'.$order->id.'/stage', [
        'stage' => 'lab',
    ])->assertUnprocessable()->assertJsonValidationErrors(['note']);

    $this->patchJson('/api/v1/subscriber/orders/'.$order->id.'/stage', [
        'stage' => 'lab',
        'note' => 'خدش في العدسة',
        'due_at' => now()->addDays(4)->toDateString(),
    ])
        ->assertOk()
        ->assertJsonPath('data.order.stage', 'lab');
});

it('rejects delivered while balance remains and notifies ready orders', function () {
    $ctx = orderContext();
    $order = makeOrder($ctx, [
        'stage' => OrderStage::Ready,
        'number' => 'J-3003',
        'total' => 100000,
        'deposit' => 40000,
        'notified_at' => null,
    ]);

    $this->patchJson('/api/v1/subscriber/orders/'.$order->id.'/stage', [
        'stage' => 'delivered',
    ])->assertUnprocessable()->assertJsonValidationErrors(['stage']);

    $this->postJson('/api/v1/subscriber/orders/'.$order->id.'/notify')
        ->assertOk()
        ->assertJsonPath('data.order.notified_at', fn ($v) => filled($v));

    $order->forceFill(['deposit' => 100000, 'insurance_share' => 0])->save();

    $this->patchJson('/api/v1/subscriber/orders/'.$order->id.'/stage', [
        'stage' => 'delivered',
    ])
        ->assertOk()
        ->assertJsonPath('data.order.stage', 'delivered');
});

it('delivers a ready order and collects the remaining balance on the invoice', function () {
    $ctx = orderContext();

    $invoice = Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'total' => 272500,
        'insurance_share' => 0,
        'paid' => 140000,
        'payment_status' => InvoicePaymentStatus::Partial,
        'cashier_id' => $ctx['user']->id,
    ]);

    $order = makeOrder($ctx, [
        'stage' => OrderStage::Ready,
        'number' => 'J-4001',
        'invoice_id' => $invoice->id,
        'total' => 272500,
        'deposit' => 140000,
        'insurance_share' => 0,
    ]);

    $this->postJson('/api/v1/subscriber/orders/'.$order->id.'/deliver', [
        'payments' => [
            ['method' => 'mada', 'amount' => 132500, 'reference' => '418273'],
        ],
        'customer_checked' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.order.stage', 'delivered')
        ->assertJsonPath('data.order.balance_due', 0)
        ->assertJsonPath('data.order.actions.can_deliver', false);

    expect(Payment::query()->where('invoice_id', $invoice->id)->sum('amount'))->toBe(132500)
        ->and((int) $invoice->fresh()->paid)->toBe(272500)
        ->and($invoice->fresh()->payment_status)->toBe(InvoicePaymentStatus::Paid)
        ->and((int) $order->fresh()->deposit)->toBe(272500);
});

it('records the delivery balance under the real installment provider', function () {
    $ctx = orderContext();
    $invoice = Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'total' => 100000,
        'insurance_share' => 0,
        'paid' => 40000,
        'payment_status' => InvoicePaymentStatus::Partial,
        'cashier_id' => $ctx['user']->id,
    ]);
    $order = makeOrder($ctx, ['stage' => OrderStage::Ready, 'invoice_id' => $invoice->id, 'total' => 100000, 'deposit' => 40000]);
    $url = '/api/v1/subscriber/orders/'.$order->id.'/deliver';

    $this->postJson($url, ['payments' => [['method' => 'tamara', 'amount' => 60000]], 'customer_checked' => true])
        ->assertStatus(422)
        ->assertJsonPath('errors', ['payments.0.reference' => ['The installment order number is required.']]);

    $this->postJson($url, [
        'payments' => [
            ['method' => 'tamara', 'amount' => 20000, 'reference' => 'TAM-1'],
            ['method' => 'transfer', 'amount' => 40000, 'reference' => 'TAB-1', 'meta' => ['provider' => 'tabby']],
        ],
        'customer_checked' => true,
    ])->assertOk();

    expect(Payment::query()->where('invoice_id', $invoice->id)->orderBy('id')->get()->map(fn (Payment $payment): string => $payment->method->value)->all())
        ->toBe(['tamara', 'tabby']);
});
it('delivers a fully paid ready order without payments', function () {
    $ctx = orderContext();
    $order = makeOrder($ctx, [
        'stage' => OrderStage::Ready,
        'number' => 'J-4002',
        'total' => 90000,
        'deposit' => 90000,
        'insurance_share' => 0,
    ]);

    $this->postJson('/api/v1/subscriber/orders/'.$order->id.'/deliver', [
        'payments' => [],
        'customer_checked' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.order.stage', 'delivered')
        ->assertJsonPath('data.order.balance_due', 0);
});

it('collects the balance once when two deliveries read the order at the same time', function () {
    $ctx = orderContext();
    $invoice = Invoice::factory()->create([
        'subscriber_id' => $ctx['user']->subscriber_id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'total' => 100000,
        'insurance_share' => 0,
        'paid' => 40000,
        'payment_status' => InvoicePaymentStatus::Partial,
        'cashier_id' => $ctx['user']->id,
    ]);
    $first = makeOrder($ctx, ['stage' => OrderStage::Ready, 'invoice_id' => $invoice->id, 'total' => 100000, 'deposit' => 40000]);
    $second = Order::query()->findOrFail($first->id);
    $data = ['payments' => [['method' => 'cash', 'amount' => 60000]]];

    app(OrderService::class)->deliver($ctx['user'], $first, $data);

    expect(fn () => app(OrderService::class)->deliver($ctx['user'], $second, $data))
        ->toThrow(ValidationException::class, 'Only ready orders can be delivered.')
        ->and((int) $invoice->fresh()->paid)->toBe(100000)
        ->and(Payment::query()->where('invoice_id', $invoice->id)->count())->toBe(1)
        ->and(OrderEvent::query()->where('order_id', $first->id)->where('stage', OrderStage::Delivered)->count())->toBe(1);
});

it('does not move an order from a stage it has already left', function () {
    $ctx = orderContext();
    $first = makeOrder($ctx, ['stage' => OrderStage::Ready, 'total' => 90000, 'deposit' => 90000]);
    $second = Order::query()->findOrFail($first->id);
    $data = ['stage' => OrderStage::Delivered->value];

    app(OrderService::class)->updateStage($ctx['user'], $first, $data);

    expect(fn () => app(OrderService::class)->updateStage($ctx['user'], $second, $data))
        ->toThrow(ValidationException::class)
        ->and(OrderEvent::query()->where('order_id', $first->id)->where('stage', OrderStage::Delivered)->count())->toBe(1);
});

it('hides orders from other shops', function () {
    $ctx = orderContext();
    $foreign = Order::factory()->create(['number' => 'J-FOREIGN']);

    $this->getJson('/api/v1/subscriber/orders/'.$foreign->id)->assertNotFound();
    $this->patchJson('/api/v1/subscriber/orders/'.$foreign->id.'/stage', [
        'stage' => 'lab',
    ])->assertNotFound();
});
