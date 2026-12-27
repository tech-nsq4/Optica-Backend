<?php

use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalTemplate;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Role;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Services\Subscriber\JournalService;
use App\Services\Subscriber\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{subscriber: Subscriber, branch: Branch, owner: User, accounts: array<string, int>}
 */
function journalTemplateContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();
    app(RoleService::class)->ensureDefaults($subscriber);
    app(JournalService::class)->ensureDefaults($subscriber);

    $branch = Branch::factory()->create(['subscriber_id' => $subscriber->id, 'code' => 'B1']);
    $owner = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
        'role_id' => Role::query()->where('subscriber_id', $subscriber->id)->where('key', 'owner')->value('id'),
    ]);

    Sanctum::actingAs($owner, ['subscriber']);

    $accounts = LedgerAccount::query()
        ->where('subscriber_id', $subscriber->id)
        ->whereIn('code', ['1', '1110', '1120204', '5120', '5130109'])
        ->pluck('id', 'code')
        ->map(fn ($id): int => (int) $id)
        ->all();

    return compact('subscriber', 'branch', 'owner', 'accounts');
}

it('creates ready journal templates with fixed or open amounts and loads them into a manual entry', function () {
    $ctx = journalTemplateContext();
    $a = $ctx['accounts'];

    $rent = $this->postJson('/api/v1/subscriber/journal/templates', [
        'name' => 'إيجار شهري',
        'notes' => 'إيجار المعرض',
        'lines' => [
            ['account_id' => $a['5120'], 'side' => 'debit', 'amount' => 500000, 'description' => 'إيجار'],
            ['account_id' => $a['1120204'], 'side' => 'credit', 'amount' => 500000],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.template.has_fixed_amounts', true)
        ->assertJsonPath('data.template.lines.0.code', '5120')
        ->assertJsonPath('data.template.lines.0.side', 'debit')
        ->assertJsonPath('data.template.lines.1.amount', 500000)
        ->assertJsonPath('data.template.created_by.id', $ctx['owner']->id)
        ->json('data.template');

    $this->postJson('/api/v1/subscriber/journal/templates', [
        'name' => 'مصروف بنكي',
        'lines' => [
            ['account_id' => $a['5130109'], 'side' => 'debit'],
            ['account_id' => $a['1120204'], 'side' => 'credit', 'amount' => null],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.template.has_fixed_amounts', false)
        ->assertJsonPath('data.template.lines.0.amount', null);

    $this->getJson('/api/v1/subscriber/journal/templates')
        ->assertOk()
        ->assertJsonCount(2, 'data.templates')
        ->assertJsonPath('data.templates.0.name', 'إيجار شهري')
        ->assertJsonPath('data.templates.1.name', 'مصروف بنكي');

    $this->postJson('/api/v1/subscriber/journal/entries', [
        'branch_id' => $ctx['branch']->id,
        'entry_date' => now('Asia/Riyadh')->toDateString(),
        'notes' => $rent['notes'],
        'lines' => array_map(fn (array $line): array => [
            'account_id' => $line['account_id'],
            'debit' => $line['side'] === 'debit' ? $line['amount'] : 0,
            'credit' => $line['side'] === 'credit' ? $line['amount'] : 0,
            'description' => $line['description'],
        ], $rent['lines']),
    ])->assertCreated()->assertJsonPath('data.entry.total', 500000);

    $this->putJson('/api/v1/subscriber/journal/templates/'.$rent['id'], [
        'name' => 'إيجار المعرض',
        'lines' => [
            ['account_id' => $a['5120'], 'side' => 'debit', 'amount' => 550000],
            ['account_id' => $a['1110'], 'side' => 'credit', 'amount' => 550000],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.template.name', 'إيجار المعرض')
        ->assertJsonPath('data.template.notes', 'إيجار المعرض')
        ->assertJsonPath('data.template.lines.1.code', '1110');

    $this->putJson('/api/v1/subscriber/journal/templates/'.$rent['id'], ['name' => 'مصروف بنكي'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name' => 'A template with this name already exists.']);

    $this->deleteJson('/api/v1/subscriber/journal/templates/'.$rent['id'])->assertOk();

    expect(JournalTemplate::query()->where('subscriber_id', $ctx['subscriber']->id)->pluck('name')->all())->toBe(['مصروف بنكي']);
});

it('rejects templates that cannot become a valid entry and hides other shops templates', function () {
    $ctx = journalTemplateContext();
    $a = $ctx['accounts'];
    $url = '/api/v1/subscriber/journal/templates';

    $this->postJson($url, [
        'name' => 'غير متزن',
        'lines' => [
            ['account_id' => $a['5120'], 'side' => 'debit', 'amount' => 1000],
            ['account_id' => $a['1110'], 'side' => 'credit', 'amount' => 900],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines' => 'When every line has an amount, debits and credits must balance.']);

    $this->postJson($url, [
        'name' => 'جهة واحدة',
        'lines' => [
            ['account_id' => $a['5120'], 'side' => 'debit'],
            ['account_id' => $a['5130109'], 'side' => 'debit'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines' => 'A template needs at least one debit line and one credit line.']);

    $this->postJson($url, [
        'name' => 'حساب رئيسي',
        'lines' => [
            ['account_id' => $a['1'], 'side' => 'debit'],
            ['account_id' => $a['1110'], 'side' => 'credit'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.0.account_id' => 'Journal lines must use active leaf accounts.']);

    $other = Subscriber::factory()->active()->create();
    app(JournalService::class)->ensureDefaults($other);
    $foreignAccount = (int) LedgerAccount::query()->where('subscriber_id', $other->id)->where('code', '1110')->value('id');

    $this->postJson($url, [
        'name' => 'حساب شركة تانية',
        'lines' => [
            ['account_id' => $a['5120'], 'side' => 'debit'],
            ['account_id' => $foreignAccount, 'side' => 'credit'],
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lines.1.account_id' => 'The selected account is invalid.']);

    $foreign = JournalTemplate::factory()->create(['subscriber_id' => $other->id]);
    $this->putJson($url.'/'.$foreign->id, ['name' => 'سرقة'])->assertNotFound();
    $this->deleteJson($url.'/'.$foreign->id)->assertNotFound();

    $viewer = Role::query()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'key' => 'journal_viewer',
        'name' => 'مراجع',
        'is_system' => false,
        'permissions' => ['journal.view'],
    ]);
    Sanctum::actingAs(User::factory()->forSubscriber($ctx['subscriber'])->create(['all_branches' => true, 'role_id' => $viewer->id]), ['subscriber']);

    $this->getJson($url)->assertOk();
    $this->postJson($url, ['name' => 'x', 'lines' => []])->assertForbidden();
});
