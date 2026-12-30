<?php

namespace App\Actions\Admin;

use App\Enums\Shared\PlanPricing;
use App\Enums\Shared\SubscriberStatus;
use App\Enums\Shared\SubscriptionStatus;
use App\Models\Admin\Admin;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\NotificationLog;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\Subscription;
use App\Models\User;
use App\Services\Subscriber\LabService;
use App\Services\Subscriber\LensOptionService;
use App\Services\Subscriber\RoleService;
use App\Services\Subscriber\SampleCatalogService;
use App\Services\Subscriber\SettingsService;
use App\Support\Admin\SubscriberLocationResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateSubscriberAction
{
    public function __construct(
        private SubscriberLocationResolver $subscriberLocationResolver,
        private RoleService $roleService,
        private SettingsService $settingsService,
        private LabService $labService,
        private LensOptionService $lensOptionService,
        private SampleCatalogService $sampleCatalogService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, ?Admin $admin = null): Subscriber
    {
        /** @var Plan $plan */
        $plan = Plan::query()->findOrFail($data['plan_id']);
        $data = $this->subscriberLocationResolver->resolve($data);

        $branchCount = max(1, (int) ($data['branch_count'] ?? 1));
        $startMode = (string) ($data['start_mode'] ?? 'trial_14');
        $discountPct = (float) ($data['discount_pct'] ?? 0);
        $billingPeriod = (string) ($data['billing_period'] ?? 'monthly');

        $status = $this->resolveStatus($startMode);
        $trialEndsAt = $this->resolveTrialEndsAt($startMode);
        $monthlyAmount = $this->calculateMonthlyAmount($plan, $branchCount, $discountPct);

        return DB::transaction(function () use ($data, $admin, $plan, $branchCount, $startMode, $discountPct, $billingPeriod, $status, $trialEndsAt, $monthlyAmount): Subscriber {
            $slug = filled($data['slug'] ?? null)
                ? Str::slug((string) $data['slug'])
                : $this->uniqueSlugFromName((string) $data['name']);

            $subscriber = Subscriber::query()->create([
                'name' => $data['name'],
                'name_en' => $data['name_en'] ?? null,
                'slug' => $slug,
                'vat_number' => $data['vat_number'] ?? null,
                'cr_number' => $data['cr_number'] ?? null,
                'city' => $data['city'] ?? null,
                'city_id' => $data['city_id'] ?? null,
                'area_id' => $data['area_id'] ?? null,
                'owner_name' => $data['owner_name'],
                'owner_phone' => $data['owner_phone'],
                'owner_email' => $data['owner_email'] ?? null,
                'status' => $status,
                'trial_ends_at' => $trialEndsAt,
                'last_activity_at' => now(),
                'auto_journal_started_at' => now(),
            ]);

            Subscription::query()->create([
                'subscriber_id' => $subscriber->id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::from($status->value),
                'monthly_amount' => $monthlyAmount,
                'branch_count' => $branchCount,
                'discount_pct' => $discountPct,
                'billing_period' => $billingPeriod,
                'start_mode' => $startMode,
                'starts_at' => now(),
                'renews_at' => $status === SubscriberStatus::Active ? now()->addMonth() : null,
                'trial_ends_at' => $trialEndsAt,
                'created_by_admin_id' => $admin?->id,
            ]);

            $branch = Branch::query()->create([
                'subscriber_id' => $subscriber->id,
                'code' => 'B1',
                'name' => (string) ($data['branch_name'] ?? 'Main Branch'),
                'city' => $data['city'] ?? null,
                'phone' => $data['branch_phone'] ?? $data['owner_phone'],
                'building_no' => $data['branch_building_no'] ?? null,
                'street' => $data['branch_street'] ?? null,
                'district' => $data['branch_district'] ?? null,
                'postal_code' => $data['branch_postal_code'] ?? null,
                'additional_no' => $data['branch_additional_no'] ?? null,
                'zatca_status' => 'not_linked',
                'is_active' => true,
            ]);

            $this->roleService->ensureDefaults($subscriber);
            $this->settingsService->ensureDefaults($subscriber);
            $this->labService->ensureDefaults($subscriber);
            $this->lensOptionService->ensureDefaults($subscriber);
            $ownerRole = $this->roleService->findByKey($subscriber, 'owner');

            if ($ownerRole === null) {
                throw ValidationException::withMessages([
                    'roles' => ['Failed to provision the shop owner role.'],
                ]);
            }

            $owner = User::query()->create([
                'subscriber_id' => $subscriber->id,
                'name' => $data['owner_name'],
                'phone' => $data['owner_phone'],
                'email' => $data['owner_email'] ?? null,
                'password' => (string) ($data['owner_password'] ?? config('platform.subscriber_auth.default_owner_password', 'password')),
                'role_id' => $ownerRole->id,
                'all_branches' => true,
                'default_branch_id' => $branch->id,
                'title' => 'Owner',
                'must_change_password' => (bool) ($data['owner_must_change_password'] ?? true),
                'is_active' => true,
            ]);

            if ((bool) ($data['seed_sample_catalog'] ?? false)) {
                $owner->setRelation('subscriber', $subscriber);
                $this->sampleCatalogService->seed($owner, $branch);
            }

            if ((bool) ($data['send_welcome_message'] ?? false)) {
                NotificationLog::query()->create([
                    'subscriber_id' => $subscriber->id,
                    'channel' => 'sms',
                    'template' => 'owner_welcome',
                    'payload' => [
                        'phone' => $data['owner_phone'],
                        'slug' => $slug,
                    ],
                    'status' => 'pending',
                ]);
            }

            return $subscriber->load(['subscription.plan', 'branches', 'users', 'cityLocation', 'area']);
        });
    }

    private function resolveStatus(string $startMode): SubscriberStatus
    {
        return match ($startMode) {
            'paid' => SubscriberStatus::Active,
            default => SubscriberStatus::Trial,
        };
    }

    private function resolveTrialEndsAt(string $startMode): ?Carbon
    {
        return match ($startMode) {
            'trial_7' => now()->addDays(7),
            'trial_30' => now()->addDays(30),
            'paid' => null,
            default => now()->addDays(14),
        };
    }

    private function calculateMonthlyAmount(Plan $plan, int $branchCount, float $discountPct): int
    {
        $base = $plan->pricing === PlanPricing::PerBranch
            ? $plan->price * $branchCount
            : $plan->price;

        if ($discountPct <= 0) {
            return (int) $base;
        }

        $discounted = $base - (int) round($base * ($discountPct / 100));

        return max(0, $discounted);
    }

    private function uniqueSlugFromName(string $name): string
    {
        $base = Str::slug($name);
        $base = $base !== '' ? $base : 'subscriber';
        $slug = $base;
        $i = 1;

        while (Subscriber::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
