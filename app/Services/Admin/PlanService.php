<?php

namespace App\Services\Admin;

use App\Enums\Shared\SubscriberStatus;
use App\Models\Shared\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class PlanService
{
    /**
     * @return Collection<int, Plan>
     */
    public function list(): Collection
    {
        return Plan::query()
            ->withCount([
                'subscriptions as subscribers_count',
                'subscriptions as active_subscribers_count' => function ($query): void {
                    $query->whereIn('status', [
                        SubscriberStatus::Active->value,
                        SubscriberStatus::PastDue->value,
                    ]);
                },
                'subscriptions as trial_subscribers_count' => function ($query): void {
                    $query->where('status', SubscriberStatus::Trial->value);
                },
                'subscriptions as suspended_subscribers_count' => function ($query): void {
                    $query->where('status', SubscriberStatus::Suspended->value);
                },
            ])
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    public function show(Plan $plan): Plan
    {
        return $plan->loadCount([
            'subscriptions as subscribers_count',
            'subscriptions as active_subscribers_count' => function ($query): void {
                $query->whereIn('status', [
                    SubscriberStatus::Active->value,
                    SubscriberStatus::PastDue->value,
                ]);
            },
            'subscriptions as trial_subscribers_count' => function ($query): void {
                $query->where('status', SubscriberStatus::Trial->value);
            },
            'subscriptions as suspended_subscribers_count' => function ($query): void {
                $query->where('status', SubscriberStatus::Suspended->value);
            },
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Plan
    {
        $payload = $this->normalizePayload($data);

        if (! filled($payload['slug'] ?? null)) {
            $payload['slug'] = $this->uniqueSlugFromName((string) $payload['name']);
        }

        $plan = Plan::query()->create($payload);

        return $this->show($plan);
    }

    /**
     * Update catalog fields only.
     * Existing subscriber subscriptions keep their monthly_amount / plan_id;
     * new price applies to new subscribers (and future renewals later).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Plan $plan, array $data): Plan
    {
        $payload = $this->normalizePayload($data, forUpdate: true);

        $plan->fill($payload);
        $plan->save();

        return $this->show($plan->fresh());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(array $data, bool $forUpdate = false): array
    {
        $payload = $data;

        if (array_key_exists('slug', $payload) && filled($payload['slug'])) {
            $payload['slug'] = Str::slug((string) $payload['slug']);
        }

        if (! $forUpdate) {
            $payload['sort'] = (int) ($payload['sort'] ?? ((int) Plan::query()->max('sort')) + 1);
            $payload['is_public'] = (bool) ($payload['is_public'] ?? true);
            $payload['is_active'] = (bool) ($payload['is_active'] ?? true);
            $payload['features'] = $payload['features'] ?? [];
        }

        return $payload;
    }

    private function uniqueSlugFromName(string $name): string
    {
        $base = Str::slug($name);
        $base = $base !== '' ? $base : 'plan';
        $slug = $base;
        $i = 1;

        while (Plan::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
