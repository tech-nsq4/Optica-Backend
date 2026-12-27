<?php

use App\Enums\Subscriber\ExpenseCategory;
use App\Enums\Subscriber\ExpensePaymentMethod;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Expense;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * @return array{user: User, subscriber: Subscriber, branch: Branch}
 */
function expenseContext(): array
{
    $subscriber = Subscriber::factory()->active()->create();

    $branch = Branch::factory()->create([
        'subscriber_id' => $subscriber->id,
        'code' => 'B1',
        'name' => 'العليا',
    ]);

    $user = User::factory()->forSubscriber($subscriber)->create([
        'all_branches' => true,
        'default_branch_id' => $branch->id,
    ]);

    Sanctum::actingAs($user, ['subscriber']);

    return compact('user', 'subscriber', 'branch');
}

it('lists expense categories', function () {
    expenseContext();

    $this->getJson('/api/v1/subscriber/expenses/categories')
        ->assertOk()
        ->assertJsonPath('data.categories.0.key', 'rent')
        ->assertJsonPath('data.categories.0.label', 'إيجار');
});

it('creates lists updates and deletes an expense with kpis', function () {
    $ctx = expenseContext();

    $create = $this->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $ctx['branch']->id,
        'expense_date' => now('Asia/Riyadh')->toDateString(),
        'category' => 'إيجار',
        'description' => 'إيجار شهر ديسمبر',
        'amount' => 100000,
        'tax' => 15000,
        'method' => 'transfer',
        'reference' => 'RENT-12',
    ])->assertCreated();

    $create
        ->assertJsonPath('data.expense.category', 'rent')
        ->assertJsonPath('data.expense.category_label', 'إيجار')
        ->assertJsonPath('data.expense.amount', 100000)
        ->assertJsonPath('data.expense.tax', 15000)
        ->assertJsonPath('data.expense.total', 115000)
        ->assertJsonPath('data.expense.method', 'transfer');

    $id = $create->json('data.expense.id');

    Expense::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'expense_date' => now('Asia/Riyadh')->toDateString(),
        'category' => ExpenseCategory::Salaries,
        'amount' => 50000,
        'tax' => 0,
        'total' => 50000,
        'method' => ExpensePaymentMethod::Cash,
    ]);

    $list = $this->getJson('/api/v1/subscriber/expenses?from='.now('Asia/Riyadh')->startOfMonth()->toDateString().'&to='.now('Asia/Riyadh')->toDateString())
        ->assertOk();

    $list
        ->assertJsonPath('data.total_net', 150000)
        ->assertJsonPath('data.total_tax', 15000)
        ->assertJsonPath('data.total_gross', 165000)
        ->assertJsonPath('data.by_category.0.category_key', 'rent')
        ->assertJsonPath('data.by_category.0.net', 100000);

    expect($list->json('data.expenses'))->toHaveCount(2);

    $this->putJson('/api/v1/subscriber/expenses/'.$id, [
        'amount' => 110000,
        'tax' => 16500,
        'description' => 'إيجار محدّث',
    ])
        ->assertOk()
        ->assertJsonPath('data.expense.amount', 110000)
        ->assertJsonPath('data.expense.tax', 16500)
        ->assertJsonPath('data.expense.total', 126500)
        ->assertJsonPath('data.expense.description', 'إيجار محدّث');

    $this->deleteJson('/api/v1/subscriber/expenses/'.$id)
        ->assertOk();

    expect(Expense::query()->whereKey($id)->exists())->toBeFalse();

    $this->getJson('/api/v1/subscriber/expenses')
        ->assertOk()
        ->assertJsonPath('data.total_net', 50000)
        ->assertJsonPath('data.total_tax', 0)
        ->assertJsonPath('data.total_gross', 50000);
});

it('rejects invalid branch and hides other subscriber expenses', function () {
    $ctx = expenseContext();
    $other = Subscriber::factory()->active()->create();
    $otherBranch = Branch::factory()->create(['subscriber_id' => $other->id]);

    $this->postJson('/api/v1/subscriber/expenses', [
        'branch_id' => $otherBranch->id,
        'expense_date' => now('Asia/Riyadh')->toDateString(),
        'category' => 'rent',
        'amount' => 1000,
        'method' => 'cash',
    ])->assertStatus(422);

    $foreign = Expense::factory()->create([
        'subscriber_id' => $other->id,
        'branch_id' => $otherBranch->id,
        'amount' => 9999,
        'tax' => 0,
        'total' => 9999,
    ]);

    $this->getJson('/api/v1/subscriber/expenses/'.$foreign->id)
        ->assertNotFound();
});

it('reduces net profit by operating expenses in the period', function () {
    $ctx = expenseContext();

    Expense::factory()->create([
        'subscriber_id' => $ctx['subscriber']->id,
        'branch_id' => $ctx['branch']->id,
        'expense_date' => now('Asia/Riyadh')->toDateString(),
        'category' => ExpenseCategory::Rent,
        'amount' => 8000,
        'tax' => 1200,
        'total' => 9200,
        'method' => ExpensePaymentMethod::Transfer,
    ]);

    $this->getJson('/api/v1/subscriber/reports/profits?preset=month')
        ->assertOk()
        ->assertJsonPath('data.operating_expenses', 8000)
        ->assertJsonPath('data.expenses_tax', 1200)
        ->assertJsonPath('data.net_profit', -8000);
});
