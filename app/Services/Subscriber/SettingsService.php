<?php

namespace App\Services\Subscriber;

use App\Http\Resources\Api\V1\Subscriber\BranchResource;
use App\Models\Shared\VatRate;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\SubscriberSetting;
use App\Models\User;
use App\Support\ColorContrast;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SettingsService
{
    public function __construct(
        private BillingService $billingService,
        private AuditLogger $auditLogger,
    ) {}

    public function ensureDefaults(Subscriber $subscriber): void
    {
        foreach ((array) config('subscriber_settings.defaults', []) as $key => $value) {
            SubscriberSetting::query()->firstOrCreate(
                [
                    'subscriber_id' => $subscriber->id,
                    'key' => $key,
                ],
                ['value' => $value],
            );
        }

        if ($subscriber->brand_color === null) {
            $subscriber->forceFill([
                'brand_color' => (string) config('subscriber_settings.default_brand_color', '#0E5E6F'),
            ])->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function show(User $user, string $tab): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        return match ($tab) {
            'organization' => ['organization' => $this->organizationPayload($subscriber)],
            'branding' => ['branding' => $this->brandingPayload($subscriber)],
            'sales' => ['sales' => $this->salesPayload($subscriber)],
            'messages' => ['messages' => $this->messagesPayload($subscriber)],
            'branches' => $this->branchesPayload($subscriber),
            'plan' => $this->billingService->subscriptionPayload($subscriber),
            default => throw ValidationException::withMessages([
                'tab' => ['Unknown settings tab.'],
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateOrganization(User $user, array $data): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $newVat = array_key_exists('vat_number', $data) ? $data['vat_number'] : $subscriber->vat_number;
        $vatChanged = (string) ($newVat ?? '') !== (string) ($subscriber->vat_number ?? '');

        if ($vatChanged && $this->hasLinkedZatcaBranches($subscriber) && empty($data['confirm_vat_change'])) {
            throw ValidationException::withMessages([
                'vat_number' => ['Changing VAT after ZATCA linking requires confirm_vat_change=true. All branches will need re-linking.'],
                'confirm_vat_change' => ['Confirmation required when VAT changes after ZATCA linking.'],
            ]);
        }

        $subscriber->fill([
            'name' => $data['name'] ?? $subscriber->name,
            'name_en' => array_key_exists('name_en', $data) ? $data['name_en'] : $subscriber->name_en,
            'vat_number' => array_key_exists('vat_number', $data) ? $data['vat_number'] : $subscriber->vat_number,
            'cr_number' => $data['cr_number'] ?? $subscriber->cr_number,
            'activity' => array_key_exists('activity', $data) ? $data['activity'] : $subscriber->activity,
            'moh_license' => array_key_exists('moh_license', $data) ? $data['moh_license'] : $subscriber->moh_license,
        ])->save();

        $this->forgetCache($subscriber);

        $fresh = $subscriber->fresh() ?? $subscriber;
        $this->auditLogger->record($user, 'settings.organization_updated', $fresh, null, [
            'name' => $fresh->name,
            'vat_number' => $fresh->vat_number,
        ]);

        $payload = ['organization' => $this->organizationPayload($fresh)];

        if ($vatChanged && $this->hasLinkedZatcaBranches($subscriber)) {
            $payload['zatca_relink_required'] = true;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateBranding(User $user, array $data): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        if (array_key_exists('brand_color', $data) && $data['brand_color'] !== null) {
            $color = strtoupper((string) $data['brand_color']);
            if (! str_starts_with($color, '#')) {
                $color = '#'.$color;
            }

            if (! ColorContrast::meetsWcagAa($color)) {
                throw ValidationException::withMessages([
                    'brand_color' => ['Brand color contrast against white must be at least 4.5:1 (WCAG AA).'],
                ]);
            }

            $subscriber->brand_color = $color;
        }

        if (array_key_exists('slug', $data) && filled($data['slug'])) {
            $slug = Str::slug((string) $data['slug']);
            $exists = Subscriber::query()
                ->where('slug', $slug)
                ->whereKeyNot($subscriber->id)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages([
                    'slug' => ['This booking slug is already taken.'],
                ]);
            }

            $subscriber->slug = $slug;
        }

        if (! empty($data['remove_logo'])) {
            $this->deleteLogoFile($subscriber);
            $subscriber->logo_path = null;
        }

        $subscriber->save();
        $this->forgetCache($subscriber);

        return ['branding' => $this->brandingPayload($subscriber->fresh() ?? $subscriber)];
    }

    /**
     * @return array<string, mixed>
     */
    public function uploadLogo(User $user, UploadedFile $file): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
        $path = $file->storeAs(
            'subscribers/'.$subscriber->id,
            'logo.'.$extension,
            'public',
        );

        $this->deleteLogoFile($subscriber, except: $path);
        $subscriber->forceFill(['logo_path' => $path])->save();
        $this->forgetCache($subscriber);

        return ['branding' => $this->brandingPayload($subscriber->fresh() ?? $subscriber)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateSales(User $user, array $data): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $current = $this->settingValue($subscriber, SubscriberSetting::KEY_SALES);
        $merged = array_merge($current, array_intersect_key($data, $current));

        $this->putSetting($subscriber, SubscriberSetting::KEY_SALES, $merged);
        $this->forgetCache($subscriber);

        return ['sales' => $this->salesPayload($subscriber)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateMessages(User $user, array $data): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $this->ensureDefaults($subscriber);

        $current = $this->settingValue($subscriber, SubscriberSetting::KEY_MESSAGES);
        $templates = ['order_ready', 'appointment_reminder', 'annual_exam_reminder'];

        foreach ($templates as $key) {
            if (! array_key_exists($key, $data) || ! is_array($data[$key])) {
                continue;
            }

            $current[$key] = [
                'enabled' => array_key_exists('enabled', $data[$key])
                    ? (bool) $data[$key]['enabled']
                    : (bool) ($current[$key]['enabled'] ?? false),
                'template' => array_key_exists('template', $data[$key])
                    ? (string) $data[$key]['template']
                    : (string) ($current[$key]['template'] ?? ''),
            ];
        }

        $this->putSetting($subscriber, SubscriberSetting::KEY_MESSAGES, $current);
        $this->forgetCache($subscriber);

        return ['messages' => $this->messagesPayload($subscriber)];
    }

    /**
     * @return array<string, mixed>
     */
    private function organizationPayload(Subscriber $subscriber): array
    {
        return [
            'name' => $subscriber->name,
            'name_en' => $subscriber->name_en,
            'vat_number' => $subscriber->vat_number,
            'cr_number' => $subscriber->cr_number,
            'activity' => $subscriber->activity,
            'moh_license' => $subscriber->moh_license,
            'has_linked_zatca' => $this->hasLinkedZatcaBranches($subscriber),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function brandingPayload(Subscriber $subscriber): array
    {
        $domain = (string) config('subscriber_settings.booking_domain', 'opticflow.sa');

        return [
            'logo_path' => $subscriber->logo_path,
            'logo_url' => $subscriber->logo_path
                ? Storage::disk('public')->url($subscriber->logo_path)
                : null,
            'brand_color' => $subscriber->brand_color ?? config('subscriber_settings.default_brand_color'),
            'brand_presets' => array_values((array) config('subscriber_settings.brand_presets', [])),
            'slug' => $subscriber->slug,
            'booking_url' => 'https://'.$subscriber->slug.'.'.$domain,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function salesPayload(Subscriber $subscriber): array
    {
        $sales = $this->settingValue($subscriber, SubscriberSetting::KEY_SALES);
        $vat = VatRate::query()->effectiveOn()->first();

        return array_merge($sales, [
            'vat_rate' => $vat ? (float) $vat->rate : 15.0,
            'vat_rate_readonly' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function messagesPayload(Subscriber $subscriber): array
    {
        $messages = $this->settingValue($subscriber, SubscriberSetting::KEY_MESSAGES);
        $subscription = $subscriber->subscription()->with('plan')->first();
        $quota = (int) ($subscription?->plan?->sms_quota ?? 0);

        return [
            'templates' => $messages,
            'sms_balance' => $quota,
            'sms_quota' => $quota,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function branchesPayload(Subscriber $subscriber): array
    {
        $branches = Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->orderBy('id')
            ->get();

        $subscription = $subscriber->subscription()->with('plan')->first();
        $limit = $subscription?->plan?->branch_limit;

        return [
            'branches' => BranchResource::collection($branches)->resolve(),
            'usage' => [
                'used' => $branches->where('is_active', true)->count(),
                'limit' => $limit !== null ? (int) $limit : null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settingValue(Subscriber $subscriber, string $key): array
    {
        $defaults = (array) config('subscriber_settings.defaults.'.$key, []);
        $row = SubscriberSetting::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('key', $key)
            ->first();

        $value = is_array($row?->value) ? $row->value : [];

        return array_replace_recursive($defaults, $value);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function putSetting(Subscriber $subscriber, string $key, array $value): void
    {
        SubscriberSetting::query()->updateOrCreate(
            [
                'subscriber_id' => $subscriber->id,
                'key' => $key,
            ],
            ['value' => $value],
        );
    }

    private function hasLinkedZatcaBranches(Subscriber $subscriber): bool
    {
        return Branch::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('zatca_status', '!=', 'not_linked')
            ->exists();
    }

    private function deleteLogoFile(Subscriber $subscriber, ?string $except = null): void
    {
        if ($subscriber->logo_path === null || $subscriber->logo_path === $except) {
            return;
        }

        if (Storage::disk('public')->exists($subscriber->logo_path)) {
            Storage::disk('public')->delete($subscriber->logo_path);
        }
    }

    private function forgetCache(Subscriber $subscriber): void
    {
        Cache::forget('subscriber_settings:'.$subscriber->id);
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
