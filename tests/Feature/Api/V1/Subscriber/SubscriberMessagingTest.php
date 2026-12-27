<?php

use App\Enums\Subscriber\OrderStage;
use App\Enums\Subscriber\PreferredChannel;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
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
