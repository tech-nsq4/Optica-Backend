<?php

use App\Enums\Subscriber\LensOptionKind;
use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Lab;
use App\Models\Subscriber\LensOption;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\LensOptionService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, user: User, customer: Customer, lab: Lab, lens: Product}
 */
function lensOptionContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    app(LensOptionService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);
    $customer = Customer::factory()->forSubscriber($subscriber)->create();
    $lab = Lab::factory()->forSubscriber($subscriber)->create(['name' => 'معمل إيسيلور']);
    $lens = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'lens')->value('id'),
        'price' => 50000,
        'track_stock' => false,
        'made_to_order' => true,
        'vat_category' => VatCategory::Standard,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('subscriber', 'branch', 'user', 'customer', 'lab', 'lens');
}

function lensOptionId(Subscriber $subscriber, LensOptionKind $kind, string $name): int
{
    return (int) LensOption::query()
        ->where('subscriber_id', $subscriber->id)
        ->where('kind', $kind->value)
        ->where('name', $name)
        ->value('id');
}

/**
 * Lens 500 SAR + 15% VAT = 575 SAR; a 25% deposit is 143.75 SAR.
 *
 * @param  array<string, mixed>  $order
 */
function sellLabOrder(array $ctx, array $order, int $paid = 14375): TestResponse
{
    return test()->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'lines' => [['product_id' => $ctx['lens']->id, 'qty' => 1]],
        'order' => array_merge([
            'lab_id' => $ctx['lab']->id,
            'due_at' => now()->addDays(3)->toDateString(),
            'deposit_pct' => 25,
        ], $order),
        'payments' => [['method' => 'cash', 'amount' => $paid]],
    ]);
}

it('seeds the default lens types and coatings for the pos picker', function () {
    lensOptionContext();

    $this->getJson('/api/v1/subscriber/lens-options?active_only=1')
        ->assertOk()
        ->assertJsonCount(4, 'data.lens_types')
        ->assertJsonCount(5, 'data.coatings')
        ->assertJsonPath('data.lens_types.0.name', 'أحادية الرؤية')
        ->assertJsonPath('data.lens_types.2.name', 'تقدمية (بروغريسيف)')
        ->assertJsonPath('data.coatings.0.name', 'مضاد للانعكاس')
        ->assertJsonPath('data.coatings.4.name', 'مستقطب');
});

it('lets the shop add, rename, deactivate and delete lens options', function () {
    lensOptionContext();

    $optionId = $this->postJson('/api/v1/subscriber/lens-options', ['kind' => 'coating', 'name' => 'طبقة كارهة للماء'])
        ->assertCreated()
        ->assertJsonPath('data.lens_option.kind', 'coating')
        ->assertJsonPath('data.lens_option.sort', 6)
        ->json('data.lens_option.id');

    $this->postJson('/api/v1/subscriber/lens-options', ['kind' => 'coating', 'name' => 'طبقة كارهة للماء'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->putJson('/api/v1/subscriber/lens-options/'.$optionId, ['name' => 'هيدروفوبيك', 'is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.lens_option.name', 'هيدروفوبيك')
        ->assertJsonPath('data.lens_option.is_active', false);

    $this->getJson('/api/v1/subscriber/lens-options?kind=coating&active_only=1')
        ->assertOk()
        ->assertJsonCount(5, 'data.coatings')
        ->assertJsonCount(0, 'data.lens_types');

    $this->deleteJson('/api/v1/subscriber/lens-options/'.$optionId)->assertOk();

    expect(LensOption::query()->find($optionId))->toBeNull();
});

it('lets cashiers read lens options but not manage them', function () {
    $ctx = lensOptionContext();
    app(RoleService::class)->ensureDefaults($ctx['subscriber']);

    $cashier = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'role_id' => Role::query()->where('subscriber_id', $ctx['subscriber']->id)->where('key', 'cashier')->value('id'),
        'default_branch_id' => $ctx['branch']->id,
    ]);
    Sanctum::actingAs($cashier, ['subscriber']);

    $this->getJson('/api/v1/subscriber/lens-options')->assertOk();
    $this->postJson('/api/v1/subscriber/lens-options', ['kind' => 'coating', 'name' => 'جديد'])->assertForbidden();
});

it('hides lens options of other shops', function () {
    lensOptionContext();
    $foreign = LensOption::factory()->create();

    $this->putJson('/api/v1/subscriber/lens-options/'.$foreign->id, ['name' => 'x y'])->assertNotFound();
});

it('stores the lens details on the lab order and keeps the names after the list changes', function () {
    $ctx = lensOptionContext();
    $progressiveId = lensOptionId($ctx['subscriber'], LensOptionKind::LensType, 'تقدمية (بروغريسيف)');
    $blueId = lensOptionId($ctx['subscriber'], LensOptionKind::Coating, 'حماية من الضوء الأزرق');
    $antiGlareId = lensOptionId($ctx['subscriber'], LensOptionKind::Coating, 'مضاد للانعكاس');

    sellLabOrder($ctx, [
        'lens_type_id' => $progressiveId,
        'coating_ids' => [$blueId, $antiGlareId],
        'tint' => 'رمادي 50%',
        'pd_right' => 31.5,
        'pd_left' => 32,
        'seg_height_right' => 18,
        'seg_height_left' => 18.5,
        'frame_source' => 'customer',
        'lab_note' => 'بدون تلوين أطراف',
    ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.order.stage', 'new');

    $order = Order::query()->sole();
    LensOption::query()->whereKey($progressiveId)->update(['name' => 'بروغريسيف بريميوم']);
    LensOption::query()->whereKey($blueId)->delete();

    $this->getJson('/api/v1/subscriber/orders/'.$order->id)
        ->assertOk()
        ->assertJsonPath('data.order.lens_type_id', $progressiveId)
        ->assertJsonPath('data.order.lens_type', 'تقدمية (بروغريسيف)')
        ->assertJsonPath('data.order.coatings', [
            ['id' => $antiGlareId, 'name' => 'مضاد للانعكاس'],
            ['id' => $blueId, 'name' => 'حماية من الضوء الأزرق'],
        ])
        ->assertJsonPath('data.order.tint', 'رمادي 50%')
        ->assertJsonPath('data.order.pd_right', 31.5)
        ->assertJsonPath('data.order.pd_left', 32)
        ->assertJsonPath('data.order.seg_height_right', 18)
        ->assertJsonPath('data.order.seg_height_left', 18.5)
        ->assertJsonPath('data.order.frame_source', 'customer')
        ->assertJsonPath('data.order.deposit', 14375);
});

it('freezes the linked prescription on the lab order and shows it for older orders', function () {
    $ctx = lensOptionContext();
    $examiner = User::factory()->forSubscriber($ctx['subscriber'])->create(['name' => 'د. ليان المالكي']);
    $prescription = Prescription::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'customer_id' => $ctx['customer']->id,
        'examiner_id' => $examiner->id,
    ]);

    sellLabOrder($ctx, ['prescription_id' => $prescription->id])->assertCreated();

    $order = Order::query()->sole();
    $prescription->update(['od_sph' => -4.00]);

    $this->getJson('/api/v1/subscriber/orders/'.$order->id)
        ->assertOk()
        ->assertJsonPath('data.order.prescription.id', $prescription->id)
        ->assertJsonPath('data.order.prescription.type', 'distance')
        ->assertJsonPath('data.order.prescription.examiner.name', 'د. ليان المالكي')
        ->assertJsonPath('data.order.prescription.od.sph', -2.25)
        ->assertJsonPath('data.order.prescription.od.cyl', -0.75)
        ->assertJsonPath('data.order.prescription.od.axis', 180)
        ->assertJsonPath('data.order.prescription.os.va', '6/6')
        ->assertJsonPath('data.order.prescription.pd_far', 63);

    $order->forceFill(['prescription_snapshot' => null])->save();

    $this->getJson('/api/v1/subscriber/orders/'.$order->id)
        ->assertOk()
        ->assertJsonPath('data.order.prescription.id', $prescription->id)
        ->assertJsonPath('data.order.prescription.od.sph', -4);
});

it('rejects inactive, wrong-kind or foreign lens options on the order', function () {
    $ctx = lensOptionContext();
    $coatingId = lensOptionId($ctx['subscriber'], LensOptionKind::Coating, 'مستقطب');
    $lensTypeId = lensOptionId($ctx['subscriber'], LensOptionKind::LensType, 'أحادية الرؤية');
    $foreignCoating = LensOption::factory()->coating()->create();

    sellLabOrder($ctx, ['lens_type_id' => $coatingId])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order.lens_type_id']);

    sellLabOrder($ctx, ['coating_ids' => [$coatingId, $foreignCoating->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order.coating_ids']);

    LensOption::query()->whereKey($lensTypeId)->update(['is_active' => false]);

    sellLabOrder($ctx, ['lens_type_id' => $lensTypeId])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order.lens_type_id']);

    sellLabOrder($ctx, ['frame_source' => 'gift'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order.frame_source']);

    expect(Order::query()->count())->toBe(0);
});

it('accepts the 25 and 75 percent deposits from the pos design', function () {
    $ctx = lensOptionContext();

    sellLabOrder($ctx, ['deposit_pct' => 75], 43125)
        ->assertCreated()
        ->assertJsonPath('data.invoice.order.balance_due', 14375);

    sellLabOrder($ctx, ['deposit_pct' => 40], 23000)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['order.deposit_pct']);
});
