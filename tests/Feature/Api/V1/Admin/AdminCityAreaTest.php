<?php

use App\Models\Admin\Admin;
use App\Models\Shared\Area;
use App\Models\Shared\City;
use App\Models\Shared\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to cities and areas', function () {
    $this->getJson('/api/v1/admin/cities')->assertUnauthorized();
    $this->getJson('/api/v1/admin/areas')->assertUnauthorized();
});

it('performs city crud for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $create = $this->postJson('/api/v1/admin/cities', [
        'name' => 'Tabuk',
        'name_ar' => 'تبوك',
        'slug' => 'tabuk',
    ])->assertCreated()
        ->assertJsonPath('data.city.slug', 'tabuk')
        ->assertJsonPath('data.city.name_ar', 'تبوك');

    $cityId = $create->json('data.city.id');

    $this->getJson('/api/v1/admin/cities')
        ->assertOk()
        ->assertJsonPath('data.cities.0.slug', 'tabuk');

    $this->putJson('/api/v1/admin/cities/'.$cityId, [
        'name_ar' => 'تبوك المحدثة',
    ])->assertOk()
        ->assertJsonPath('data.city.name_ar', 'تبوك المحدثة');

    $this->deleteJson('/api/v1/admin/cities/'.$cityId)
        ->assertOk();

    expect(City::query()->find($cityId))->toBeNull()
        ->and(City::withTrashed()->find($cityId)?->trashed())->toBeTrue();
});

it('performs area crud scoped to a city', function () {
    $admin = Admin::factory()->create();
    $city = City::factory()->create(['slug' => 'riyadh', 'name_ar' => 'الرياض']);

    Sanctum::actingAs($admin, ['admin']);

    $create = $this->postJson('/api/v1/admin/areas', [
        'city_id' => $city->id,
        'name' => 'Olaya',
        'name_ar' => 'العليا',
        'slug' => 'olaya',
    ])->assertCreated()
        ->assertJsonPath('data.area.slug', 'olaya')
        ->assertJsonPath('data.area.city_id', $city->id);

    $areaId = $create->json('data.area.id');

    $this->getJson('/api/v1/admin/areas?city_id='.$city->id)
        ->assertOk()
        ->assertJsonPath('data.areas.0.slug', 'olaya');

    $this->putJson('/api/v1/admin/areas/'.$areaId, [
        'name_ar' => 'العليا الجديدة',
    ])->assertOk()
        ->assertJsonPath('data.area.name_ar', 'العليا الجديدة');

    $this->deleteJson('/api/v1/admin/areas/'.$areaId)->assertOk();

    expect(Area::withTrashed()->find($areaId)?->trashed())->toBeTrue();
});

it('creates a subscriber with city_id and area_id', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create();
    $city = City::factory()->create(['name_ar' => 'الرياض', 'slug' => 'riyadh']);
    $area = Area::factory()->create([
        'city_id' => $city->id,
        'name_ar' => 'العليا',
        'slug' => 'olaya',
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/subscribers', [
        'name' => 'محل الرياض',
        'slug' => 'riyadh-shop',
        'city_id' => $city->id,
        'area_id' => $area->id,
        'owner_name' => 'أحمد',
        'owner_phone' => '501112233',
        'plan_id' => $plan->id,
        'start_mode' => 'trial_14',
    ])
        ->assertCreated()
        ->assertJsonPath('data.subscriber.city', 'الرياض')
        ->assertJsonPath('data.subscriber.city_id', $city->id)
        ->assertJsonPath('data.subscriber.area_id', $area->id)
        ->assertJsonPath('data.subscriber.location.city.slug', 'riyadh')
        ->assertJsonPath('data.subscriber.location.area.slug', 'olaya');
});

it('rejects area that does not belong to the selected city', function () {
    $admin = Admin::factory()->create();
    $plan = Plan::factory()->create();
    $riyadh = City::factory()->create(['slug' => 'riyadh']);
    $jeddah = City::factory()->create(['slug' => 'jeddah']);
    $jeddahArea = Area::factory()->create(['city_id' => $jeddah->id, 'slug' => 'corniche']);

    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/subscribers', [
        'name' => 'محل خاطئ',
        'slug' => 'bad-shop',
        'city_id' => $riyadh->id,
        'area_id' => $jeddahArea->id,
        'owner_name' => 'أحمد',
        'owner_phone' => '501112233',
        'plan_id' => $plan->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['area_id']);
});
