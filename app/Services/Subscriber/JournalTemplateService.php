<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\JournalTemplate;
use App\Models\Subscriber\LedgerAccount;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Ready journal entries: accounts and sides, with fixed amounts or amounts filled when used.
 */
class JournalTemplateService
{
    /**
     * @return Collection<int, JournalTemplate>
     */
    public function index(User $user): Collection
    {
        $subscriber = $this->subscriberOrFail($user);

        return JournalTemplate::query()
            ->with('creator')
            ->where('subscriber_id', $subscriber->id)
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array{name: string, notes?: string|null, lines: list<array{account_id: int, side: string, amount?: int|null, description?: string|null}>}  $data
     */
    public function create(User $user, array $data): JournalTemplate
    {
        $subscriber = $this->subscriberOrFail($user);
        $name = trim((string) $data['name']);
        $this->assertUniqueName($subscriber->id, $name);

        return JournalTemplate::query()->create([
            'subscriber_id' => $subscriber->id,
            'name' => $name,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
            'lines' => $this->normalizeLines($subscriber, $data['lines']),
            'created_by' => $user->id,
        ])->load('creator');
    }

    /**
     * @param  array{name?: string, notes?: string|null, lines?: list<array{account_id: int, side: string, amount?: int|null, description?: string|null}>}  $data
     */
    public function update(User $user, JournalTemplate $template, array $data): JournalTemplate
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->assertOwns($subscriber, $template);

        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            $this->assertUniqueName($subscriber->id, $name, (int) $template->id);
            $template->name = $name;
        }

        if (array_key_exists('notes', $data)) {
            $template->notes = filled($data['notes']) ? trim((string) $data['notes']) : null;
        }

        if (array_key_exists('lines', $data)) {
            $template->lines = $this->normalizeLines($subscriber, $data['lines']);
        }

        $template->save();

        return $template->load('creator');
    }

    public function delete(User $user, JournalTemplate $template): void
    {
        $this->assertOwns($this->subscriberOrFail($user), $template);

        $template->delete();
    }

    /**
     * Accounts used by the templates, keyed by id, so lines can show code and name.
     *
     * @param  iterable<JournalTemplate>  $templates
     * @return array<int, LedgerAccount>
     */
    public function accountsFor(iterable $templates): array
    {
        $ids = [];
        foreach ($templates as $template) {
            foreach ($template->lines as $line) {
                $ids[] = (int) $line['account_id'];
            }
        }

        return LedgerAccount::query()->whereIn('id', array_unique($ids))->get()->keyBy('id')->all();
    }

    /**
     * @param  list<array{account_id: int, side: string, amount?: int|null, description?: string|null}>  $lines
     * @return list<array{account_id: int, side: string, amount: int|null, description: string|null}>
     */
    private function normalizeLines(Subscriber $subscriber, array $lines): array
    {
        $accounts = LedgerAccount::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereIn('id', array_map(fn (array $line): int => (int) $line['account_id'], $lines))
            ->get()
            ->keyBy('id');

        $normalized = [];
        foreach ($lines as $index => $line) {
            $account = $accounts->get((int) $line['account_id']);

            if ($account === null) {
                throw ValidationException::withMessages([
                    'lines.'.$index.'.account_id' => ['The selected account is invalid.'],
                ]);
            }

            if ($account->is_group || ! $account->is_active) {
                throw ValidationException::withMessages([
                    'lines.'.$index.'.account_id' => ['Journal lines must use active leaf accounts.'],
                ]);
            }

            $normalized[] = [
                'account_id' => (int) $account->id,
                'side' => (string) $line['side'],
                'amount' => filled($line['amount'] ?? null) ? (int) $line['amount'] : null,
                'description' => filled($line['description'] ?? null) ? trim((string) $line['description']) : null,
            ];
        }

        $sides = array_column($normalized, 'side');
        if (! in_array(JournalTemplate::SIDE_DEBIT, $sides, true) || ! in_array(JournalTemplate::SIDE_CREDIT, $sides, true)) {
            throw ValidationException::withMessages([
                'lines' => ['A template needs at least one debit line and one credit line.'],
            ]);
        }

        $amounts = array_column($normalized, 'amount');
        if (! in_array(null, $amounts, true)) {
            $signed = array_map(
                fn (array $line): int => $line['side'] === JournalTemplate::SIDE_DEBIT ? (int) $line['amount'] : -(int) $line['amount'],
                $normalized,
            );

            if (array_sum($signed) !== 0) {
                throw ValidationException::withMessages([
                    'lines' => ['When every line has an amount, debits and credits must balance.'],
                ]);
            }
        }

        return $normalized;
    }

    private function assertUniqueName(int $subscriberId, string $name, ?int $ignoreId = null): void
    {
        $exists = JournalTemplate::query()
            ->where('subscriber_id', $subscriberId)
            ->where('name', $name)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => ['A template with this name already exists.'],
            ]);
        }
    }

    private function assertOwns(Subscriber $subscriber, JournalTemplate $template): void
    {
        if ((int) $template->subscriber_id !== (int) $subscriber->id) {
            abort(404);
        }
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return $subscriber;
    }
}
