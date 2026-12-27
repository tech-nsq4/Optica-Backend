<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\LensOptionKind;
use App\Models\Subscriber\LensOption;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class LensOptionService
{
    /**
     * @var array<string, list<string>>
     */
    private const DEFAULTS = [
        'lens_type' => [
            'أحادية الرؤية',
            'ثنائية البؤرة',
            'تقدمية (بروغريسيف)',
            'مكتبية / قراءة',
        ],
        'coating' => [
            'مضاد للانعكاس',
            'حماية من الضوء الأزرق',
            'فوتوكروميك (تتغمق بالشمس)',
            'مقاوم للخدش',
            'مستقطب',
        ],
    ];

    /**
     * Seeds the default lens types and coatings once, so a shop that deletes them does not get them back.
     */
    public function ensureDefaults(Subscriber $subscriber): void
    {
        if (LensOption::query()->where('subscriber_id', $subscriber->id)->exists()) {
            return;
        }

        foreach (self::DEFAULTS as $kind => $names) {
            foreach ($names as $index => $name) {
                LensOption::query()->create([
                    'subscriber_id' => $subscriber->id,
                    'kind' => $kind,
                    'name' => $name,
                    'is_active' => true,
                    'sort' => $index + 1,
                ]);
            }
        }
    }

    /**
     * @param  array{kind?: string|null, active_only?: bool|null}  $filters
     * @return Collection<int, LensOption>
     */
    public function list(User $user, array $filters = []): Collection
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        return LensOption::query()
            ->where('subscriber_id', $subscriber->id)
            ->when(filled($filters['kind'] ?? null), fn ($query) => $query->where('kind', (string) $filters['kind']))
            ->when(($filters['active_only'] ?? false) === true, fn ($query) => $query->where('is_active', true))
            ->orderBy('kind')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array{kind: string, name: string, is_active?: bool, sort?: int|null}  $data
     */
    public function create(User $user, array $data): LensOption
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $kind = LensOptionKind::from((string) $data['kind']);
        $name = trim((string) $data['name']);
        $this->assertUniqueName($subscriber->id, $kind, $name);

        return LensOption::query()->create([
            'subscriber_id' => $subscriber->id,
            'kind' => $kind,
            'name' => $name,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort' => isset($data['sort'])
                ? (int) $data['sort']
                : (int) LensOption::query()->where('subscriber_id', $subscriber->id)->where('kind', $kind->value)->max('sort') + 1,
        ]);
    }

    /**
     * @param  array{name?: string, is_active?: bool, sort?: int|null}  $data
     */
    public function update(User $user, LensOption $option, array $data): LensOption
    {
        $this->assertOwns($user, $option);

        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            $this->assertUniqueName((int) $option->subscriber_id, $option->kind, $name, $option->id);
            $option->name = $name;
        }

        if (array_key_exists('is_active', $data)) {
            $option->is_active = (bool) $data['is_active'];
        }

        if (array_key_exists('sort', $data) && $data['sort'] !== null) {
            $option->sort = (int) $data['sort'];
        }

        $option->save();

        return $option;
    }

    /**
     * Orders keep the option name as a snapshot, so deleting an option never changes past orders.
     */
    public function delete(User $user, LensOption $option): void
    {
        $this->assertOwns($user, $option);

        $option->delete();
    }

    /**
     * Active lens type of the shop, or a validation error on the given field.
     */
    public function activeLensType(Subscriber $subscriber, ?int $lensTypeId, string $field = 'order.lens_type_id'): ?LensOption
    {
        if ($lensTypeId === null) {
            return null;
        }

        $lensType = LensOption::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('kind', LensOptionKind::LensType->value)
            ->where('is_active', true)
            ->find($lensTypeId);

        if ($lensType === null) {
            throw ValidationException::withMessages([
                $field => ['The selected lens type is invalid.'],
            ]);
        }

        return $lensType;
    }

    /**
     * @param  list<int>  $coatingIds
     * @return list<array{id: int, name: string}>
     */
    public function activeCoatingsSnapshot(Subscriber $subscriber, array $coatingIds, string $field = 'order.coating_ids'): array
    {
        $coatingIds = array_values(array_unique(array_map('intval', $coatingIds)));

        if ($coatingIds === []) {
            return [];
        }

        $coatings = LensOption::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('kind', LensOptionKind::Coating->value)
            ->where('is_active', true)
            ->whereKey($coatingIds)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name']);

        if ($coatings->count() !== count($coatingIds)) {
            throw ValidationException::withMessages([
                $field => ['One or more selected coatings are invalid.'],
            ]);
        }

        return $coatings
            ->map(fn (LensOption $coating): array => ['id' => (int) $coating->id, 'name' => (string) $coating->name])
            ->values()
            ->all();
    }

    private function assertUniqueName(int $subscriberId, LensOptionKind $kind, string $name, ?int $ignoreId = null): void
    {
        $exists = LensOption::query()
            ->where('subscriber_id', $subscriberId)
            ->where('kind', $kind->value)
            ->where('name', $name)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => ['This option already exists.'],
            ]);
        }
    }

    private function assertOwns(User $user, LensOption $option): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $option->subscriber_id !== (int) $subscriber->id) {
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
