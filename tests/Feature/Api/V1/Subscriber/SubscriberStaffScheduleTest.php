<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\StaffSchedule;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('manages staff schedules crud', function () {
    $subscriber = Subscriber::factory()->active()->create();
    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);
    $examiner = User::factory()->forSubscriber($subscriber)->create([
        'name' => 'د. ليان المالكي',
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'is_active' => true,
    ]);
    Sanctum::actingAs($examiner, ['subscriber']);

    $created = $this->postJson('/api/v1/subscriber/staff-schedules', [
        'branch_id' => $branch->id,
        'examiner_id' => $examiner->id,
        'day_of_week' => 1,
        'starts_at' => '09:00',
        'ends_at' => '17:00',
    ])
        ->assertCreated()
        ->assertJsonPath('data.schedule.day_of_week', 1)
        ->assertJsonPath('data.schedule.starts_at', '09:00');

    $id = $created->json('data.schedule.id');

    $this->getJson('/api/v1/subscriber/staff-schedules?examiner_id='.$examiner->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.schedules');

    $this->putJson('/api/v1/subscriber/staff-schedules/'.$id, [
        'starts_at' => '10:00',
        'ends_at' => '18:00',
    ])
        ->assertOk()
        ->assertJsonPath('data.schedule.starts_at', '10:00')
        ->assertJsonPath('data.schedule.ends_at', '18:00');

    $this->postJson('/api/v1/subscriber/staff-schedules', [
        'branch_id' => $branch->id,
        'examiner_id' => $examiner->id,
        'day_of_week' => 1,
        'starts_at' => '12:00',
        'ends_at' => '14:00',
    ])->assertUnprocessable();

    $this->deleteJson('/api/v1/subscriber/staff-schedules/'.$id)
        ->assertOk();

    expect(StaffSchedule::query()->whereKey($id)->exists())->toBeFalse();
});
