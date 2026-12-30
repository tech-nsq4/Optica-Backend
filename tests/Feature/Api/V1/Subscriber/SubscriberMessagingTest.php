<?php

use App\Contracts\Messaging\MessageGateway;
use App\Enums\Subscriber\OrderStage;
use App\Enums\Subscriber\PreferredChannel;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\Lab;
use App\Models\Subscriber\NotificationLog;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Messaging\FakeMessageGateway;
use App\Services\Subscriber\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('sends an order-ready message and logs it', function () {
    $subscriber = Subscriber::factory()->active()->create(['name' => 'بصريات النور']);
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'name' => 'الملز',
    ]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $lab = Lab::factory()->forSubscriber($subscriber)->create();
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'name' => 'سارة',
        'phone' => '551234999',
        'preferred_channel' => PreferredChannel::Whatsapp,
    ]);

    app(SettingsService::class)->ensureDefaults($subscriber);

    Sanctum::actingAs($user, ['subscriber']);

    $order = Order::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'lab_id' => $lab->id,
        'cashier_id' => $user->id,
        'number' => 'J-9001',
        'stage' => OrderStage::Ready,
        'total' => 100000,
        'deposit' => 40000,
        'insurance_share' => 0,
        'notified_at' => null,
    ]);

    $this->postJson('/api/v1/subscriber/orders/'.$order->id.'/notify')
        ->assertOk()
        ->assertJsonPath('data.order.notified_at', fn ($v) => filled($v));

    $log = NotificationLog::query()->first();
    expect($log)->not->toBeNull()
        ->and($log->channel)->toBe('whatsapp')
        ->and($log->template)->toBe('order_ready')
        ->and($log->status)->toBe('sent')
        ->and($log->payload['body'] ?? '')->toContain('سارة')
        ->and($log->payload['body'] ?? '')->toContain('J-9001');

    /** @var FakeMessageGateway $gateway */
    $gateway = app(FakeMessageGateway::class);
    expect($gateway->sent)->toHaveCount(1)
        ->and($gateway->sent[0]['channel'])->toBe('whatsapp')
        ->and($gateway->sent[0]['to'])->toBe('551234999');
});

it('uses sms when the customer prefers sms', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $lab = Lab::factory()->forSubscriber($subscriber)->create();
    $customer = Customer::factory()->forSubscriber($subscriber)->create([
        'phone' => '551234888',
        'preferred_channel' => PreferredChannel::Sms,
    ]);

    app(SettingsService::class)->ensureDefaults($subscriber);
    Sanctum::actingAs($user, ['subscriber']);

    $order = Order::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'lab_id' => $lab->id,
        'stage' => OrderStage::Ready,
        'number' => 'J-9002',
        'notified_at' => null,
    ]);

    $this->postJson('/api/v1/subscriber/orders/'.$order->id.'/notify')->assertOk();

    expect(NotificationLog::query()->value('channel'))->toBe('sms');
});

it('sends the message written by the shop at any stage', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
    $user = User::factory()->forSubscriber($subscriber)->create(['all_branches' => true, 'default_branch_id' => $branch->id]);
    $order = Order::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => Customer::factory()->forSubscriber($subscriber)->create()->id,
        'lab_id' => Lab::factory()->forSubscriber($subscriber)->create()->id,
        'stage' => OrderStage::Lab,
        'notified_at' => null,
    ]);
    Sanctum::actingAs($user, ['subscriber']);
    $url = '/api/v1/subscriber/orders/'.$order->id.'/notify';

    $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('stage');
    $this->postJson($url, ['message' => str_repeat('a', 1001)])->assertUnprocessable()->assertJsonValidationErrors('message');
    $this->postJson($url, ['message' => 'طلبك هيتأخر يومين'])
        ->assertOk()
        ->assertJsonPath('data.order.notified_at', null)
        ->assertJsonPath('data.order.events.0.stage', 'lab')
        ->assertJsonPath('data.order.events.0.note', 'message sent via whatsapp');

    expect(app(FakeMessageGateway::class)->sent)->toHaveCount(1)
        ->and(app(FakeMessageGateway::class)->sent[0]['body'])->toBe('طلبك هيتأخر يومين');
});

it('does not report an undelivered order message as sent', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id]);
    $user = User::factory()->forSubscriber($subscriber)->create(['all_branches' => true, 'default_branch_id' => $branch->id]);
    $order = Order::factory()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => Customer::factory()->forSubscriber($subscriber)->create()->id,
        'lab_id' => Lab::factory()->forSubscriber($subscriber)->create()->id,
        'stage' => OrderStage::Ready,
        'notified_at' => null,
    ]);
    $this->mock(MessageGateway::class)
        ->shouldReceive('send')
        ->andReturn(['ok' => false, 'provider_ref' => null, 'error' => 'down']);
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/orders/'.$order->id.'/notify', ['message' => 'جاهزة'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message');

    expect($order->fresh()->notified_at)->toBeNull()
        ->and(NotificationLog::query()->value('status'))->toBe('failed');
});

it('sends the invoice summary to its customer within the visible branches', function () {
    $subscriber = Subscriber::factory()->active()->create(['name' => 'بصريات النور']);
    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $otherBranch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B2']);
    $customer = Customer::factory()->forSubscriber($subscriber)->create(['phone' => '551234777']);
    $attributes = [
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'total' => 57500,
        'insurance_share' => 10000,
        'paid' => 20000,
    ];
    $invoice = Invoice::factory()->create([...$attributes, 'number' => 'INV-SEND-1', 'issued_at' => '2026-12-28 22:30:00']);
    $walkIn = Invoice::factory()->create([...$attributes, 'number' => 'INV-SEND-2', 'customer_id' => null]);
    $hidden = Invoice::factory()->create([...$attributes, 'number' => 'INV-SEND-3', 'branch_id' => $otherBranch->id]);
    Sanctum::actingAs(User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => false,
        'default_branch_id' => $branch->id,
    ]), ['subscriber']);

    $this->postJson('/api/v1/subscriber/invoices/'.$invoice->id.'/send')
        ->assertOk()
        ->assertJsonPath('data.channel', 'whatsapp');
    $this->postJson('/api/v1/subscriber/invoices/'.$walkIn->id.'/send')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('invoice');
    $this->postJson('/api/v1/subscriber/invoices/'.$hidden->id.'/send')->assertNotFound();

    $sent = app(FakeMessageGateway::class)->sent;
    expect($sent)->toHaveCount(1)
        ->and($sent[0]['to'])->toBe('551234777')
        ->and($sent[0]['body'])->toContain('INV-SEND-1', 'بصريات النور', '2026-12-29', '575.00', '100.00', '200.00', '275.00');
});
