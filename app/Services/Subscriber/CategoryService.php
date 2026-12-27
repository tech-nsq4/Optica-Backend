<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber\Category;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    /**
     * @var list<array{slug: string, name: string, name_ar: string, requires_brand: bool, track_stock_default: bool, sort: int}>
     */
    public const DEFAULTS = [
        ['slug' => 'frame', 'name' => 'Frame', 'name_ar' => 'إطار', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 1],
        ['slug' => 'lens', 'name' => 'Lens', 'name_ar' => 'عدسة طبية', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 2],
        ['slug' => 'contact', 'name' => 'Contact lens', 'name_ar' => 'عدسة لاصقة', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 3],
        ['slug' => 'sunglass', 'name' => 'Sunglass', 'name_ar' => 'نظارة شمسية', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 4],
        ['slug' => 'accessory', 'name' => 'Accessory', 'name_ar' => 'إكسسوار', 'requires_brand' => true, 'track_stock_default' => true, 'sort' => 5],
        ['slug' => 'service', 'name' => 'Service', 'name_ar' => 'خدمة', 'requires_brand' => false, 'track_stock_default' => false, 'sort' => 6],
    ];

    /**
     * @return Collection<int, Category>
     */
    public function list(User $user): Collection
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        return Category::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    public function show(User $user, Category $category): Category
    {
        $this->assertOwns($user, $category);

        return $category;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Category
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $slug = $this->uniqueSlug(
            $subscriber,
            filled($data['slug'] ?? null) ? (string) $data['slug'] : (string) $data['name'],
        );

        return Category::query()->create([
            'subscriber_id' => $subscriber->id,
            'name' => $data['name'],
            'name_ar' => $data['name_ar'] ?? null,
            'slug' => $slug,
            'requires_brand' => (bool) ($data['requires_brand'] ?? true),
            'track_stock_default' => (bool) ($data['track_stock_default'] ?? true),
            'sort' => (int) ($data['sort'] ?? 100),
            'is_system' => false,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Category $category, array $data): Category
    {
        $this->assertOwns($user, $category);

        if ($category->is_system && isset($data['slug']) && (string) $data['slug'] !== $category->slug) {
            throw ValidationException::withMessages([
                'slug' => ['System category slug cannot be changed.'],
            ]);
        }

        $category->fill([
            'name' => $data['name'] ?? $category->name,
            'name_ar' => array_key_exists('name_ar', $data) ? $data['name_ar'] : $category->name_ar,
            'requires_brand' => array_key_exists('requires_brand', $data)
                ? (bool) $data['requires_brand']
                : $category->requires_brand,
            'track_stock_default' => array_key_exists('track_stock_default', $data)
                ? (bool) $data['track_stock_default']
                : $category->track_stock_default,
            'sort' => isset($data['sort']) ? (int) $data['sort'] : $category->sort,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $category->is_active,
        ]);

        if (! $category->is_system && filled($data['slug'] ?? null)) {
            $category->slug = $this->uniqueSlug($category->subscriber, (string) $data['slug'], $category->id);
        }

        $category->save();

        return $category->fresh() ?? $category;
    }

    public function delete(User $user, Category $category): void
    {
        $this->assertOwns($user, $category);

        if ($category->is_system) {
            throw ValidationException::withMessages([
                'category' => ['System categories cannot be deleted.'],
            ]);
        }

        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'category' => ['Category has products and cannot be deleted.'],
            ]);
        }

        $category->delete();
    }

    public function ensureDefaults(Subscriber $subscriber): void
    {
        foreach (self::DEFAULTS as $row) {
            Category::query()->firstOrCreate(
                [
                    'subscriber_id' => $subscriber->id,
                    'slug' => $row['slug'],
                ],
                [
                    'name' => $row['name'],
                    'name_ar' => $row['name_ar'],
                    'requires_brand' => $row['requires_brand'],
                    'track_stock_default' => $row['track_stock_default'],
                    'sort' => $row['sort'],
                    'is_system' => true,
                    'is_active' => true,
                ],
            );
        }
    }

    public function findForSubscriber(Subscriber $subscriber, int $categoryId): Category
    {
        $this->ensureDefaults($subscriber);

        $category = Category::query()
            ->where('subscriber_id', $subscriber->id)
            ->whereKey($categoryId)
            ->first();

        if ($category === null) {
            throw ValidationException::withMessages([
                'category_id' => ['The selected category is invalid.'],
            ]);
        }

        return $category;
    }

    private function uniqueSlug(Subscriber $subscriber, string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value);
        $base = $base !== '' ? $base : 'category';
        $slug = $base;
        $i = 1;

        while (
            Category::query()
                ->where('subscriber_id', $subscriber->id)
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private function assertOwns(User $user, Category $category): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $category->subscriber_id !== (int) $subscriber->id) {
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
