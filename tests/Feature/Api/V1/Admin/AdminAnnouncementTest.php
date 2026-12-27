<?php

use App\Enums\Admin\AnnouncementType;
use App\Models\Admin\Admin;
use App\Models\Admin\Announcement;
use App\Models\Admin\PlatformAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('rejects unauthenticated access to announcements', function () {
    $this->getJson('/api/v1/admin/announcements')->assertUnauthorized();
    $this->postJson('/api/v1/admin/announcements', [])->assertUnauthorized();
});

it('lists announcements for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    Announcement::factory()->create([
        'message' => 'Scheduled maintenance tonight',
        'type' => AnnouncementType::Warning,
        'starts_on' => '2026-11-04',
        'ends_on' => '2026-11-08',
    ]);

    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/announcements')
        ->assertOk()
        ->assertJsonPath('data.announcements.0.message', 'Scheduled maintenance tonight')
        ->assertJsonPath('data.announcements.0.type', AnnouncementType::Warning->value);
});

it('publishes an announcement for an authenticated admin', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/announcements', [
        'message' => 'صيانة مجدولة ليلة الجمعة.',
        'type' => AnnouncementType::Info->value,
        'starts_on' => '2026-11-04',
        'ends_on' => '2026-11-08',
    ])
        ->assertCreated()
        ->assertJsonPath('data.announcement.message', 'صيانة مجدولة ليلة الجمعة.')
        ->assertJsonPath('data.announcement.type', AnnouncementType::Info->value)
        ->assertJsonPath('data.announcement.starts_on', '2026-11-04')
        ->assertJsonPath('data.announcement.ends_on', '2026-11-08');

    expect(Announcement::query()->count())->toBe(1)
        ->and(PlatformAuditLog::query()->where('action', 'admin.announcement.published')->exists())->toBeTrue();
});

it('validates announcement create payload', function () {
    $admin = Admin::factory()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->postJson('/api/v1/admin/announcements', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['message', 'type', 'starts_on', 'ends_on']);

    $this->postJson('/api/v1/admin/announcements', [
        'message' => 'Bad dates',
        'type' => AnnouncementType::Info->value,
        'starts_on' => '2026-11-10',
        'ends_on' => '2026-11-01',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['ends_on']);
});
