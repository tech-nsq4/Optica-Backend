<?php

use App\Enums\Admin\SupportMessageAuthorType;
use App\Enums\Admin\SupportTicketPriority;
use App\Enums\Admin\SupportTicketStatus;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Admin\SupportMessage;
use App\Models\Admin\SupportTicket;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Admin\SupportTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{admin: Admin, ticket: SupportTicket, shopUser: User}
 */
function supportContext(): array
{
    $admin = Admin::factory()->create();
    $subscriber = Subscriber::factory()->active()->create(['name' => 'عيون الخليج']);
    $shopUser = User::factory()->forSubscriber($subscriber)->create(['name' => 'ماجد الزهراني']);

    $ticket = app(SupportTicketService::class)->open($shopUser, [
        'subject' => 'فواتير فرع جدة مرفوضة من زاتكا',
        'body' => '3 فواتير من فرع جدة ظهرت مرفوضة من الصبح.',
        'priority' => SupportTicketPriority::Urgent->value,
        'context' => ['page' => 'zatca', 'branch' => 'جدة'],
    ]);

    return compact('admin', 'ticket', 'shopUser');
}

it('rejects unauthenticated access to support tickets', function () {
    $this->getJson('/api/v1/admin/support/tickets')->assertUnauthorized();
});

it('forbids finance admins from viewing support tickets', function () {
    $admin = Admin::factory()->finance()->create();
    Sanctum::actingAs($admin, ['admin']);

    $this->getJson('/api/v1/admin/support/tickets')->assertForbidden();
});

it('lists open tickets with status counts', function () {
    $ctx = supportContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    SupportTicket::factory()->closed()->create([
        'subscriber_id' => $ctx['shopUser']->subscriber_id,
        'user_id' => $ctx['shopUser']->id,
        'number' => 2500,
    ]);

    $this->getJson('/api/v1/admin/support/tickets?status=open')
        ->assertOk()
        ->assertJsonPath('data.tickets.0.subject', 'فواتير فرع جدة مرفوضة من زاتكا')
        ->assertJsonPath('data.tickets.0.priority', 'urgent')
        ->assertJsonPath('data.tickets.0.subscriber.name', 'عيون الخليج')
        ->assertJsonPath('data.counts.open', 1)
        ->assertJsonPath('data.counts.closed', 1);
});

it('shows a ticket thread', function () {
    $ctx = supportContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->getJson('/api/v1/admin/support/tickets/'.$ctx['ticket']->id)
        ->assertOk()
        ->assertJsonPath('data.ticket.number', $ctx['ticket']->number)
        ->assertJsonPath('data.ticket.messages.0.author_type', SupportMessageAuthorType::TenantUser->value)
        ->assertJsonPath('data.ticket.messages.0.author.name', 'ماجد الزهراني')
        ->assertJsonPath('data.ticket.context.page', 'zatca');
});

it('replies to a ticket and moves it to waiting_shop', function () {
    $ctx = supportContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/support/tickets/'.$ctx['ticket']->id.'/replies', [
        'body' => 'نراجعها الآن. الخطأ BR-KSA-37.',
    ])
        ->assertOk()
        ->assertJsonPath('data.ticket.status', SupportTicketStatus::WaitingShop->value)
        ->assertJsonPath('data.ticket.assignee.id', $ctx['admin']->id)
        ->assertJsonPath('data.ticket.messages.1.author_type', SupportMessageAuthorType::PlatformUser->value)
        ->assertJsonPath('data.ticket.messages.1.body', 'نراجعها الآن. الخطأ BR-KSA-37.');

    expect($ctx['ticket']->fresh()->first_response_at)->not->toBeNull()
        ->and(PlatformAuditLog::query()->where('action', 'admin.support.replied')->exists())->toBeTrue();
});

it('assigns a ticket to a support agent', function () {
    $ctx = supportContext();
    $agent = Admin::factory()->support()->create(['name' => 'سارة']);
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/support/tickets/'.$ctx['ticket']->id.'/assign', [
        'assignee_id' => $agent->id,
    ])
        ->assertOk()
        ->assertJsonPath('data.ticket.assignee.name', 'سارة');

    expect(PlatformAuditLog::query()->where('action', 'admin.support.assigned')->exists())->toBeTrue();
});

it('closes a ticket', function () {
    $ctx = supportContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/support/tickets/'.$ctx['ticket']->id.'/close', [
        'note' => 'تم حل المشكلة وإعادة الإرسال.',
    ])
        ->assertOk()
        ->assertJsonPath('data.ticket.status', SupportTicketStatus::Closed->value)
        ->assertJsonPath('data.ticket.closed_at', fn ($v) => filled($v));

    expect(SupportMessage::query()->where('ticket_id', $ctx['ticket']->id)->count())->toBe(2)
        ->and(PlatformAuditLog::query()->where('action', 'admin.support.closed')->exists())->toBeTrue();
});

it('rejects replies on closed tickets', function () {
    $ctx = supportContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/support/tickets/'.$ctx['ticket']->id.'/close')->assertOk();

    $this->postJson('/api/v1/admin/support/tickets/'.$ctx['ticket']->id.'/replies', [
        'body' => 'محاولة بعد الإغلاق',
    ])->assertUnprocessable()->assertJsonValidationErrors(['ticket']);
});

it('validates reply body', function () {
    $ctx = supportContext();
    Sanctum::actingAs($ctx['admin'], ['admin']);

    $this->postJson('/api/v1/admin/support/tickets/'.$ctx['ticket']->id.'/replies', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body']);
});
