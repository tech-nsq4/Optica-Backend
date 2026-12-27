<?php

namespace App\Actions\Admin;

use App\Models\Subscriber\Subscriber;
use App\Support\Admin\SubscriberLocationResolver;
use Illuminate\Support\Str;

class UpdateSubscriberAction
{
    public function __construct(private SubscriberLocationResolver $subscriberLocationResolver) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Subscriber $subscriber, array $data): Subscriber
    {
        if (array_key_exists('slug', $data) && filled($data['slug'])) {
            $data['slug'] = Str::slug((string) $data['slug']);
        }

        if (! array_key_exists('city_id', $data) && $subscriber->city_id !== null) {
            $data['city_id'] = $subscriber->city_id;
        }

        if (array_key_exists('city_id', $data) || array_key_exists('area_id', $data)) {
            $data = $this->subscriberLocationResolver->resolve($data);
        }

        $subscriber->fill($data);
        $subscriber->save();

        return $subscriber->fresh(['subscription.plan', 'branches', 'cityLocation', 'area'])?->loadCount('branches')
            ?? $subscriber->load(['subscription.plan', 'branches', 'cityLocation', 'area'])->loadCount('branches');
    }
}
