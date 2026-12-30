<?php

use App\Models\Shared\Insurer;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\CustomerInsurance;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function customerUser(): User
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'Main',
        'building_no' => '1234',
        'street' => 'Street',
        'district' => 'District',
        'city' => 'Riyadh',
        'postal_code' => '12345',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    return User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
}

it('rejects unauthenticated access to customers', function () {
    $this->getJson('/api/v1/subscriber/customers')->assertUnauthorized();
    $this->postJson('/api/v1/subscriber/customers', [])->assertUnauthorized();
});

it('creates a customer scoped to the shop with insurance history', function () {
    $user = customerUser();
    $insurer = Insurer::factory()->create([
        'name' => 'Bupa Arabia',
        'name_ar' => 'بوبا العربية',
        'nphies_payer_id' => 'INS-BUPA',
        'is_active' => true,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/customers', [
        'name' => 'سارة العتيبي',
        'phone' => '+966551234871',
        'national_id' => '1098765432',
        'gender' => 'female',
        'preferred_channel' => 'whatsapp',
        'insurer_id' => $insurer->id,
        'policy_no' => 'BUP-778120',
        'member_no' => '40028871-02',
        'class' => 'VIP',
        'optical_cap' => 80000,
        'expires_at' => now()->addYear()->toDateString(),
        'health_data_consent' => true,
        'marketing_consent' => true,
    ])
        ->assertCreated()
        ->assertJsonPath('data.customer.phone', '551234871')
        ->assertJsonPath('data.customer.insurance.policy_no', 'BUP-778120')
        ->assertJsonPath('data.customer.insurance.insurer.nphies_payer_id', 'INS-BUPA')
        ->assertJsonPath('data.customer.health_data_consent', true);

    $this->assertDatabaseHas('customers', [
        'subscriber_id' => $user->subscriber_id,
        'phone' => '551234871',
        'name' => 'سارة العتيبي',
    ]);

    expect(CustomerInsurance::query()->count())->toBe(1);
});

it('lists only the shop customers and supports insurance filters', function () {
    $user = customerUser();
    $other = Subscriber::factory()->active()->create();
    $insurer = Insurer::factory()->create(['is_active' => true]);

    $valid = Customer::factory()->forSubscriber($user->subscriber)->create(['name' => 'Valid Customer', 'phone' => '551111111']);
    CustomerInsurance::factory()->create([
        'customer_id' => $valid->id,
        'insurer_id' => $insurer->id,
        'expires_at' => now()->addMonth()->toDateString(),
    ]);

    $expired = Customer::factory()->forSubscriber($user->subscriber)->create(['name' => 'Expired Customer', 'phone' => '552222222']);
    CustomerInsurance::factory()->expired()->create([
        'customer_id' => $expired->id,
        'insurer_id' => $insurer->id,
    ]);

    Customer::factory()->forSubscriber($user->subscriber)->create(['name' => 'No Insurance', 'phone' => '553333333']);
    Customer::factory()->create(['subscriber_id' => $other->id, 'phone' => '554444444', 'name' => 'Other Shop']);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/customers')
        ->assertOk()
        ->assertJsonCount(3, 'data.customers');

    $this->getJson('/api/v1/subscriber/customers?insurance=valid')
        ->assertOk()
        ->assertJsonCount(1, 'data.customers')
        ->assertJsonPath('data.customers.0.phone', '551111111');

    $this->getJson('/api/v1/subscriber/customers?insurance=none')
        ->assertOk()
        ->assertJsonCount(1, 'data.customers')
        ->assertJsonPath('data.customers.0.phone', '553333333');

    $this->getJson('/api/v1/subscriber/customers?q=552222222')
        ->assertOk()
        ->assertJsonCount(1, 'data.customers')
        ->assertJsonPath('data.customers.0.name', 'Expired Customer');
});

it('looks up customer by phone within the same shop', function () {
    $user = customerUser();
    Customer::factory()->forSubscriber($user->subscriber)->create([
        'name' => 'سارة العتيبي',
        'phone' => '551234871',
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/customers/lookup?phone=966551234871')
        ->assertOk()
        ->assertJsonPath('data.exists', true)
        ->assertJsonPath('data.customer.phone', '551234871');

    $this->getJson('/api/v1/subscriber/customers/lookup?phone=559999999')
        ->assertOk()
        ->assertJsonPath('data.exists', false)
        ->assertJsonPath('data.customer', null);
});

it('updates customer and appends a new insurance row', function () {
    $user = customerUser();
    $insurer = Insurer::factory()->create(['is_active' => true]);
    $customer = Customer::factory()->forSubscriber($user->subscriber)->create([
        'phone' => '551234871',
        'name' => 'سارة',
    ]);
    CustomerInsurance::factory()->create([
        'customer_id' => $customer->id,
        'insurer_id' => $insurer->id,
        'policy_no' => 'OLD-1',
        'expires_at' => now()->addMonth()->toDateString(),
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->putJson('/api/v1/subscriber/customers/'.$customer->id, [
        'name' => 'سارة العتيبي',
        'insurer_id' => $insurer->id,
        'policy_no' => 'BUP-778120',
        'expires_at' => now()->addYear()->toDateString(),
    ])
        ->assertOk()
        ->assertJsonPath('data.customer.name', 'سارة العتيبي')
        ->assertJsonPath('data.customer.insurance.policy_no', 'BUP-778120');

    expect(CustomerInsurance::query()->where('customer_id', $customer->id)->count())->toBe(2);
});

it('archives a customer instead of hard delete', function () {
    $user = customerUser();
    $customer = Customer::factory()->forSubscriber($user->subscriber)->create(['phone' => '551234871']);

    Sanctum::actingAs($user, ['subscriber']);

    $this->deleteJson('/api/v1/subscriber/customers/'.$customer->id)
        ->assertOk()
        ->assertJsonPath('message', 'Customer archived successfully.');

    $this->assertDatabaseHas('customers', [
        'id' => $customer->id,
    ]);

    expect($customer->fresh()->archived_at)->not->toBeNull();

    $this->getJson('/api/v1/subscriber/customers/'.$customer->id)->assertNotFound();
});

it('returns visit count and last exam fields on the customer file', function () {
    $user = customerUser();
    $customer = Customer::factory()->forSubscriber($user->subscriber)->create(['phone' => '551234871']);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/customers/'.$customer->id)
        ->assertOk()
        ->assertJsonPath('data.customer.visits_count', 0)
        ->assertJsonPath('data.customer.last_exam_at', null)
        ->assertJsonPath('data.customer.last_exam_date', null);
});

it('hides another shop customer', function () {
    $user = customerUser();
    $foreign = Customer::factory()->create();

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/customers/'.$foreign->id)->assertNotFound();
});

it('validates required customer fields', function () {
    $user = customerUser();
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/customers', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'phone', 'health_data_consent']);
});
