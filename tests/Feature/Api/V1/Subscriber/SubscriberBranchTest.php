<?php

use App\Models\Shared\Plan;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function branchUser(): User
{
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::query()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'فرع العليا',
        'phone' => '0112345670',
        'building_no' => '7421',
        'street' => 'طريق العليا',
        'district' => 'العليا',
        'city' => 'الرياض',
        'postal_code' => '12241',
        'additional_no' => '2208',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    return User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
}

it('lists branches for the authenticated shop', function () {
    $user = branchUser();
    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/branches')
        ->assertOk()
        ->assertJsonCount(1, 'data.branches')
        ->assertJsonPath('data.branches.0.code', 'B1')
        ->assertJsonPath('data.branches.0.name', 'فرع العليا');
});

it('creates a branch with national address and auto code', function () {
    $user = branchUser();
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/branches', [
        'name' => 'فرع الخبر',
        'phone' => '0138765430',
        'building_no' => '3318',
        'street' => 'طريق الملك فهد',
        'district' => 'الثقبة',
        'city' => 'الخبر',
        'postal_code' => '34623',
        'additional_no' => '7745',
    ])
        ->assertCreated()
        ->assertJsonPath('data.branch.name', 'فرع الخبر')
        ->assertJsonPath('data.branch.code', 'B2')
        ->assertJsonPath('data.branch.building_no', '3318')
        ->assertJsonPath('data.branch.postal_code', '34623');

    expect(Branch::query()->where('subscriber_id', $user->subscriber_id)->count())->toBe(2);
});

it('rejects invalid national address fields', function () {
    $user = branchUser();
    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/branches', [
        'name' => 'فرع ناقص',
        'building_no' => '12',
        'street' => 'شارع',
        'district' => 'حي',
        'city' => 'الرياض',
        'postal_code' => '123',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['building_no', 'postal_code']);
});

it('updates a branch without changing its code', function () {
    $user = branchUser();
    $branch = Branch::query()->where('subscriber_id', $user->subscriber_id)->firstOrFail();
    Sanctum::actingAs($user, ['subscriber']);

    $this->putJson('/api/v1/subscriber/branches/'.$branch->id, [
        'name' => 'فرع العليا المحدث',
        'building_no' => '7421',
        'street' => 'طريق العليا العام',
        'district' => 'العليا',
        'city' => 'الرياض',
        'postal_code' => '12241',
    ])
        ->assertOk()
        ->assertJsonPath('data.branch.name', 'فرع العليا المحدث')
        ->assertJsonPath('data.branch.code', 'B1');
});

it('hides another shop branch with 404', function () {
    $user = branchUser();
    $other = Subscriber::factory()->active()->create();
    $foreign = Branch::query()->create([
        'subscriber_id' => $other->id,
        'code' => 'B1',
        'name' => 'Foreign',
        'building_no' => '1111',
        'street' => 'Street',
        'district' => 'District',
        'city' => 'City',
        'postal_code' => '12345',
        'zatca_status' => 'not_linked',
        'is_active' => true,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->getJson('/api/v1/subscriber/branches/'.$foreign->id)->assertNotFound();
});

it('enforces the plan branch limit', function () {
    $user = branchUser();
    $plan = Plan::factory()->create(['branch_limit' => 1]);
    Subscription::query()->create([
        'subscriber_id' => $user->subscriber_id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'monthly_amount' => 24900,
        'branch_count' => 1,
        'discount_pct' => 0,
        'billing_period' => 'monthly',
        'start_mode' => 'paid',
        'starts_at' => now(),
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    $this->postJson('/api/v1/subscriber/branches', [
        'name' => 'فرع زائد',
        'building_no' => '2222',
        'street' => 'شارع',
        'district' => 'حي',
        'city' => 'جدة',
        'postal_code' => '23456',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['branch']);
});
