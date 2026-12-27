<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\JournalLine;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\CategoryService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, owner: User, today: string, lastMonth: string}
 */
function fixedAssetContext(bool $autoJournal = true): array
{
    $factory = Subscriber::factory()->active();
    $subscriber = ($autoJournal ? $factory->withAutoJournal() : $factory)->create();
    app(CategoryService::class)->ensureDefaults($subscriber);
    app(RoleService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    Sanctum::actingAs($owner, ['subscriber']);

    return [
        'subscriber' => $subscriber,
        'branch' => $branch,
        'owner' => $owner,
        'today' => now('Asia/Riyadh')->toDateString(),
        'lastMonth' => now('Asia/Riyadh')->subMonthNoOverflow()->format('Y-m'),
    ];
}

/**
 * @return array<string, int>
 */
function fixedAssetNetByCode(string $sourceType, int $sourceId): array
{
    $totals = [];

    JournalLine::query()
        ->with('account')
        ->whereHas('entry', fn ($query) => $query->where('source_type', $sourceType)->where('source_id', $sourceId))
        ->get()
        ->each(function (JournalLine $line) use (&$totals): void {
            $code = $line->account->code;
            $totals[$code] = ($totals[$code] ?? 0) + (int) $line->debit - (int) $line->credit;
        });

    return array_filter($totals, fn (int $net): bool => $net !== 0);
}

it('buys an asset, catches up missed depreciation months, sells it at a loss and unwinds everything', function () {
    $ctx = fixedAssetContext();
    $acquiredAt = now('Asia/Riyadh')->subMonthsNoOverflow(3)->startOfMonth()->addDays(9)->toDateString();

    $assetId = $this->postJson('/api/v1/subscriber/fixed-assets', [
        'branch_id' => $ctx['branch']->id,
        'name' => 'جهاز فحص النظر',
        'category' => 'أجهزة',
        'acquisition_type' => 'purchase',
        'acquired_at' => $acquiredAt,
        'cost' => 1200000,
        'vat' => 180000,
        'useful_life_months' => 60,
        'payment_account' => 'bank',
        'reference' => 'INV-778',
    ])
        ->assertCreated()
        ->assertJsonPath('data.asset.status', 'active')
        ->assertJsonPath('data.asset.monthly_depreciation', 20000)
        ->assertJsonPath('data.asset.book_value', 1200000)
        ->json('data.asset.id');

    expect(fixedAssetNetByCode('fixed_asset', $assetId))
        ->toEqual(['1210' => 1200000, '1150202' => 180000, '1120204' => -1380000]);
    $this->getJson('/api/v1/subscriber/treasury?from='.$acquiredAt.'&to='.$acquiredAt)
        ->assertJsonPath('data.bank.out', 1380000);

    $url = '/api/v1/subscriber/fixed-assets/depreciation';

    $this->getJson($url.'/preview?month='.now('Asia/Riyadh')->format('Y-m'))
        ->assertStatus(422)
        ->assertJsonPath('errors.month.0', 'The depreciation month has not ended yet.');

    $this->getJson($url.'/preview?month='.$ctx['lastMonth'])
        ->assertOk()
        ->assertJsonPath('data.total', 60000)
        ->assertJsonPath('data.lines.0.monthly', 20000)
        ->assertJsonPath('data.lines.0.amount', 60000)
        ->assertJsonPath('data.branches.0.branch_id', $ctx['branch']->id);

    $runId = $this->postJson($url, ['month' => $ctx['lastMonth']])
        ->assertCreated()
        ->assertJsonPath('data.run.total', 60000)
        ->assertJsonPath('data.run.lines.0.name', 'جهاز فحص النظر')
        ->json('data.run.id');

    expect(fixedAssetNetByCode('depreciation', $runId))->toEqual(['5170' => 60000, '1219' => -60000]);

    $this->postJson($url, ['month' => $ctx['lastMonth']])
        ->assertStatus(422)
        ->assertJsonPath('errors.month.0', 'Depreciation is already recorded through '.$ctx['lastMonth'].'.');

    $this->getJson('/api/v1/subscriber/fixed-assets')
        ->assertOk()
        ->assertJsonPath('data.assets.0.accumulated_depreciation', 60000)
        ->assertJsonPath('data.assets.0.book_value', 1140000)
        ->assertJsonPath('data.totals.book_value', 1140000)
        ->assertJsonPath('data.depreciated_through', $ctx['lastMonth']);

    $this->postJson('/api/v1/subscriber/fixed-assets/'.$assetId.'/void', ['reason' => 'خطأ'])
        ->assertStatus(422)
        ->assertJsonPath('errors.asset.0', 'Cancel the depreciation runs of this asset first.');

    $this->postJson('/api/v1/subscriber/fixed-assets/'.$assetId.'/dispose', [
        'disposed_at' => $ctx['today'],
        'proceeds' => 1000000,
        'vat' => 150000,
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('account');

    $this->postJson('/api/v1/subscriber/fixed-assets/'.$assetId.'/dispose', [
        'disposed_at' => $ctx['today'],
        'proceeds' => 1000000,
        'vat' => 150000,
        'account' => 'cash',
        'reason' => 'بيع لمحل آخر',
    ])
        ->assertOk()
        ->assertJsonPath('data.asset.status', 'disposed')
        ->assertJsonPath('data.asset.disposal.gain_loss', -140000);

    expect(fixedAssetNetByCode('fixed_asset_disposal', $assetId))
        ->toEqual(['1110' => 1150000, '1219' => 60000, '5180' => 140000, '1210' => -1200000, '2130' => -150000]);
    $this->getJson('/api/v1/subscriber/treasury?from='.$ctx['today'].'&to='.$ctx['today'])
        ->assertJsonPath('data.cash.in', 1150000);

    $this->postJson($url.'/'.$runId.'/cancel')
        ->assertStatus(422)
        ->assertJsonPath('errors.run.0', 'Cancel the disposal of جهاز فحص النظر first.');

    $this->postJson('/api/v1/subscriber/fixed-assets/'.$assetId.'/cancel-disposal', ['reason' => 'تراجع المشتري'])
        ->assertOk()
        ->assertJsonPath('data.asset.status', 'active')
        ->assertJsonPath('data.asset.disposal', null);
    expect(fixedAssetNetByCode('fixed_asset_disposal', $assetId))->toBe([]);

    $this->postJson($url.'/'.$runId.'/cancel', ['reason' => 'مراجعة'])
        ->assertOk()
        ->assertJsonPath('data.run.status', 'cancelled');
    expect(fixedAssetNetByCode('depreciation', $runId))->toBe([]);

    $this->postJson('/api/v1/subscriber/fixed-assets/'.$assetId.'/void', ['reason' => 'تسجيل بالخطأ'])
        ->assertOk()
        ->assertJsonPath('data.asset.status', 'voided');
    expect(fixedAssetNetByCode('fixed_asset', $assetId))->toBe([]);
    $this->getJson('/api/v1/subscriber/treasury?from='.$acquiredAt.'&to='.$acquiredAt)
        ->assertJsonPath('data.bank.out', 0);
});

it('registers an old owned asset against capital and requires depreciation before scrapping it', function () {
    $ctx = fixedAssetContext();
    $acquiredAt = now('Asia/Riyadh')->subMonthsNoOverflow(2)->startOfMonth()->addDays(4)->toDateString();
    $store = fn (array $overrides = []) => $this->postJson('/api/v1/subscriber/fixed-assets', [
        'branch_id' => $ctx['branch']->id,
        'name' => 'أثاث المعرض',
        'acquisition_type' => 'existing',
        'acquired_at' => $acquiredAt,
        'cost' => 600000,
        'opening_depreciation' => 240000,
        'useful_life_months' => 24,
        ...$overrides,
    ]);

    $store(['opening_depreciation' => 700000])
        ->assertStatus(422)
        ->assertJsonPath('errors.opening_depreciation.0', 'The prior depreciation cannot exceed the cost.');
    $store(['acquisition_type' => 'purchase'])
        ->assertStatus(422)
        ->assertJsonPath('errors.payment_account.0', 'Choose whether the asset was paid from the cash box or the bank.');

    $assetId = $store()
        ->assertCreated()
        ->assertJsonPath('data.asset.acquisition_type', 'existing')
        ->assertJsonPath('data.asset.monthly_depreciation', 15000)
        ->assertJsonPath('data.asset.accumulated_depreciation', 240000)
        ->assertJsonPath('data.asset.book_value', 360000)
        ->json('data.asset.id');

    expect(fixedAssetNetByCode('fixed_asset', $assetId))
        ->toEqual(['1210' => 600000, '1219' => -240000, '3100' => -360000]);

    $dispose = fn (string $date) => $this->postJson('/api/v1/subscriber/fixed-assets/'.$assetId.'/dispose', [
        'disposed_at' => $date,
        'reason' => 'تالف',
    ]);

    $dispose($ctx['today'])
        ->assertStatus(422)
        ->assertJsonPath('errors.disposed_at.0', 'Record depreciation through '.$ctx['lastMonth'].' before disposing this asset.');

    $this->postJson('/api/v1/subscriber/fixed-assets/depreciation', ['month' => $ctx['lastMonth']])
        ->assertCreated()
        ->assertJsonPath('data.run.total', 30000);

    $dispose(now('Asia/Riyadh')->subMonthNoOverflow()->endOfMonth()->toDateString())
        ->assertStatus(422)
        ->assertJsonPath('errors.disposed_at.0', 'Depreciation of this asset is recorded through '.$ctx['lastMonth'].'; the disposal date must be after that month.');

    $dispose($ctx['today'])
        ->assertOk()
        ->assertJsonPath('data.asset.status', 'disposed')
        ->assertJsonPath('data.asset.disposal.gain_loss', -330000);

    expect(fixedAssetNetByCode('fixed_asset_disposal', $assetId))
        ->toEqual(['1219' => 270000, '5180' => 330000, '1210' => -600000]);
});

it('carries held assets into the auto-journal opening entry and keeps depreciation to all-branch staff', function () {
    $ctx = fixedAssetContext(autoJournal: false);

    $assetId = $this->postJson('/api/v1/subscriber/fixed-assets', [
        'branch_id' => $ctx['branch']->id,
        'name' => 'كمبيوتر الكاشير',
        'acquisition_type' => 'existing',
        'acquired_at' => $ctx['today'],
        'cost' => 400000,
        'opening_depreciation' => 100000,
        'useful_life_months' => 36,
    ])->assertCreated()->json('data.asset.id');

    expect(JournalEntry::query()->where('source_type', 'fixed_asset')->where('source_id', $assetId)->exists())->toBeFalse();

    $this->postJson('/api/v1/subscriber/journal/auto/start')->assertOk();

    expect(fixedAssetNetByCode('opening', $ctx['branch']->id))
        ->toEqual(['1210' => 400000, '1219' => -100000, '3100' => -300000]);

    $accountant = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'branch_accountant',
        'name' => 'محاسب فرع',
        'is_system' => false,
        'permissions' => ['purchases.pay', 'reports.profit'],
    ]);
    $branchUser = User::factory()->forSubscriber($ctx['subscriber'])->create([
        'all_branches' => false,
        'default_branch_id' => $ctx['branch']->id,
        'role_id' => $accountant->id,
    ]);
    $branchUser->branches()->sync([$ctx['branch']->id]);
    Sanctum::actingAs($branchUser, ['subscriber']);

    $this->getJson('/api/v1/subscriber/fixed-assets')->assertOk()->assertJsonCount(1, 'data.assets');
    $this->postJson('/api/v1/subscriber/fixed-assets/depreciation', ['month' => $ctx['lastMonth']])->assertForbidden();
    $this->getJson('/api/v1/subscriber/fixed-assets/depreciation')->assertForbidden();
});
