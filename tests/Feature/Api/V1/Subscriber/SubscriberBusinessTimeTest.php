<?php

use App\Enums\Subscriber\VatCategory;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Product;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Stock;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * One 575 SAR mada sale at 01:00 Riyadh on 2026-06-15, which is still 2026-06-14 in UTC.
 *
 * @return array{subscriber: Subscriber, branch: Branch, owner: User}
 */
function businessTimeAfterMidnightSale(): array
{
    test()->travelTo(Carbon::parse('2026-06-15 01:00:00', BusinessTime::TIMEZONE));

    $subscriber = Subscriber::factory()->active()->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    app(RoleService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);

    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    $product = Product::factory()->forSubscriber($subscriber)->create([
        'category_id' => (int) $subscriber->categories()->where('slug', 'frame')->value('id'),
        'sku' => 'FR-TZ-1',
        'price' => 50000,
        'cost' => 20000,
        'track_stock' => true,
        'made_to_order' => false,
        'vat_category' => VatCategory::Standard,
    ]);

    Stock::query()->create([
        'subscriber_id' => $subscriber->id,
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'qty' => 5,
        'avg_cost' => 20000,
    ]);

    Sanctum::actingAs($owner, ['subscriber']);

    test()->postJson('/api/v1/subscriber/sales', [
        'idempotency_key' => (string) Str::uuid(),
        'branch_id' => $branch->id,
        'lines' => [['product_id' => $product->id, 'qty' => 1]],
        'payments' => [['method' => 'mada', 'amount' => 57500, 'reference' => 'RRN-TZ-001']],
    ])->assertCreated();

    return ['subscriber' => $subscriber, 'branch' => $branch, 'owner' => $owner];
}

it('counts a sale made after midnight on its riyadh day everywhere', function () {
    $ctx = businessTimeAfterMidnightSale();

    expect(DB::table('invoices')->value('issued_at'))->toStartWith('2026-06-14 22:00');

    $this->getJson('/api/v1/subscriber/invoices?from=2026-06-15&to=2026-06-15')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->getJson('/api/v1/subscriber/invoices?from=2026-06-14&to=2026-06-14')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);

    $this->getJson('/api/v1/subscriber/dashboard')
        ->assertOk()
        ->assertJsonPath('data.kpis.sales_today.amount', 57500);

    $daily = $this->getJson('/api/v1/subscriber/reports/sales?from=2026-06-14&to=2026-06-15')
        ->assertOk()
        ->json('data.daily');

    expect($daily)->toEqual([
        ['day' => '2026-06-14', 'net' => 0, 'invoices' => 0],
        ['day' => '2026-06-15', 'net' => 57500, 'invoices' => 1],
    ]);

    $settle = fn (string $date) => $this->postJson('/api/v1/subscriber/treasury/card-settlements', [
        'branch_id' => $ctx['branch']->id,
        'settle_date' => $date,
        'network' => 'mada',
        'gross' => 100,
    ]);

    $settle('2026-06-14')
        ->assertStatus(422)
        ->assertJsonPath('errors.gross.0', 'The settlement exceeds the branch mada balance of 0.00 SAR.');

    $settle('2026-06-15')->assertCreated();
});

it('maps riyadh days to utc bounds and groups utc instants by riyadh date', function () {
    expect(BusinessTime::dayStart('2026-06-15')->format('Y-m-d H:i:s'))->toBe('2026-06-14 21:00:00')
        ->and(BusinessTime::dayEnd('2026-06-15')->format('Y-m-d H:i:s'))->toBe('2026-06-15 20:59:59')
        ->and(BusinessTime::dayStart(Carbon::parse('2026-06-15 23:30:00', BusinessTime::TIMEZONE))->format('Y-m-d H:i:s'))->toBe('2026-06-14 21:00:00')
        ->and(BusinessTime::utc(Carbon::parse('2026-06-15 00:00:00', BusinessTime::TIMEZONE))->format('Y-m-d H:i:s'))->toBe('2026-06-14 21:00:00');

    $days = collect(['2026-06-14 20:59:59', '2026-06-14 21:00:00', '2026-06-15 20:59:59', '2026-06-15 21:00:00'])
        ->map(fn (string $instant): string => (string) DB::selectOne('select '.BusinessTime::localDateSql('?').' as day', [$instant])->day)
        ->all();

    expect($days)->toBe(['2026-06-14', '2026-06-15', '2026-06-15', '2026-06-16']);
});
