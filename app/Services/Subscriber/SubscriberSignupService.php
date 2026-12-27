<?php

namespace App\Services\Subscriber;

use App\Actions\Admin\CreateSubscriberAction;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriberSignupService
{
    private const CHALLENGE_PREFIX = 'subscriber_signup_challenge:';

    private const SESSION_PREFIX = 'subscriber_signup_session:';

    /**
     * @var list<string>
     */
    private const RESERVED_SLUGS = ['admin', 'www', 'api', 'app'];

    public function __construct(
        private CreateSubscriberAction $createSubscriberAction,
        private SubscriberAuthService $subscriberAuthService,
    ) {}

    /**
     * @return array{sent: bool, challenge_token: string, expires_at: string}
     */
    public function startAccount(string $name, string $phone, string $password): array
    {
        $challengeToken = Str::random(64);
        $expiresAt = now()->addMinutes($this->otpTtlMinutes());
        $code = $this->otpCode();

        Cache::put(self::CHALLENGE_PREFIX.$challengeToken, [
            'name' => $name,
            'phone' => $phone,
            'password' => Crypt::encryptString($password),
            'code_hash' => Hash::make($code),
        ], $expiresAt);

        return [
            'sent' => true,
            'challenge_token' => $challengeToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * @return array{signup_token: string, expires_at: string}
     */
    public function verifyAccount(string $challengeToken, string $code): array
    {
        $cacheKey = self::CHALLENGE_PREFIX.$challengeToken;
        $payload = Cache::get($cacheKey);

        if (! is_array($payload) || ! isset($payload['name'], $payload['phone'], $payload['password'], $payload['code_hash'])) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid.'],
            ]);
        }

        if (! Hash::check($code, $payload['code_hash'])) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid.'],
            ]);
        }

        Cache::forget($cacheKey);

        $signupToken = Str::random(64);
        $expiresAt = now()->addMinutes($this->sessionTtlMinutes());

        Cache::put(self::SESSION_PREFIX.$signupToken, [
            'owner_name' => $payload['name'],
            'owner_phone' => $payload['phone'],
            'password' => $payload['password'],
            'organization' => null,
        ], $expiresAt);

        return [
            'signup_token' => $signupToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $organization
     * @return array{signup_token: string, organization: array<string, mixed>}
     */
    public function saveOrganization(string $signupToken, array $organization): array
    {
        $session = $this->sessionOrFail($signupToken);

        $slug = Str::slug((string) $organization['slug']);

        if ($slug === '' || in_array($slug, self::RESERVED_SLUGS, true)) {
            throw ValidationException::withMessages([
                'slug' => ['The selected slug is invalid.'],
            ]);
        }

        if (Subscriber::query()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'slug' => ['The slug has already been taken.'],
            ]);
        }

        if (! ($organization['accept_terms'] ?? false)) {
            throw ValidationException::withMessages([
                'accept_terms' => ['You must accept the terms of use.'],
            ]);
        }

        $session['organization'] = [
            'name' => $organization['name'],
            'slug' => $slug,
            'vat_number' => $organization['vat_number'] ?? null,
            'cr_number' => $organization['cr_number'],
            'city_id' => $organization['city_id'] ?? null,
            'area_id' => $organization['area_id'] ?? null,
            'branch_count' => max(1, (int) ($organization['branch_count'] ?? 1)),
            'deals_with_insurance' => (bool) ($organization['deals_with_insurance'] ?? false),
        ];

        Cache::put(
            self::SESSION_PREFIX.$signupToken,
            $session,
            now()->addMinutes($this->sessionTtlMinutes()),
        );

        return [
            'signup_token' => $signupToken,
            'organization' => $session['organization'],
        ];
    }

    /**
     * @param  array<string, mixed>  $branch
     * @return array{token: string, token_type: string, expires_at: string|null, must_change_password: bool, user: User, subscriber: Subscriber}
     */
    public function completeWithBranch(string $signupToken, array $branch): array
    {
        $session = $this->sessionOrFail($signupToken);

        if (! is_array($session['organization'] ?? null)) {
            throw ValidationException::withMessages([
                'signup_token' => ['Complete the organization step before creating the first branch.'],
            ]);
        }

        /** @var array<string, mixed> $organization */
        $organization = $session['organization'];

        $plan = $this->defaultSignupPlan();
        $password = Crypt::decryptString((string) $session['password']);

        $subscriber = $this->createSubscriberAction->handle([
            'name' => $organization['name'],
            'slug' => $organization['slug'],
            'vat_number' => $organization['vat_number'],
            'cr_number' => $organization['cr_number'],
            'city_id' => $organization['city_id'],
            'area_id' => $organization['area_id'] ?? null,
            'owner_name' => $session['owner_name'],
            'owner_phone' => $session['owner_phone'],
            'owner_password' => $password,
            'owner_must_change_password' => false,
            'plan_id' => $plan->id,
            'branch_count' => $organization['branch_count'],
            'start_mode' => 'trial_14',
        ]);

        /** @var Branch|null $firstBranch */
        $firstBranch = $subscriber->branches->first();

        if ($firstBranch !== null) {
            $firstBranch->forceFill([
                'name' => $branch['name'],
                'phone' => $branch['phone'] ?? $session['owner_phone'],
                'city' => $branch['city'] ?? $subscriber->city,
                'building_no' => $branch['building_no'] ?? null,
                'street' => $branch['street'] ?? null,
                'district' => $branch['district'] ?? null,
                'postal_code' => $branch['postal_code'] ?? null,
                'additional_no' => $branch['additional_no'] ?? null,
            ])->save();
        }

        Cache::forget(self::SESSION_PREFIX.$signupToken);

        /** @var User $user */
        $user = $subscriber->users()->where('phone', $session['owner_phone'])->firstOrFail();

        $auth = $this->subscriberAuthService->issueSession($user);

        return [
            ...$auth,
            'subscriber' => $subscriber->fresh(['subscription.plan', 'branches', 'cityLocation', 'area']) ?? $subscriber,
        ];
    }

    /**
     * @return array{slug: string, available: bool}
     */
    public function slugAvailability(string $slug): array
    {
        $normalized = Str::slug($slug);

        $available = $normalized !== ''
            && strlen($normalized) >= 3
            && strlen($normalized) <= 30
            && ! in_array($normalized, self::RESERVED_SLUGS, true)
            && ! Subscriber::query()->where('slug', $normalized)->exists();

        return [
            'slug' => $normalized,
            'available' => $available,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionOrFail(string $signupToken): array
    {
        $payload = Cache::get(self::SESSION_PREFIX.$signupToken);

        if (! is_array($payload) || ! isset($payload['owner_name'], $payload['owner_phone'], $payload['password'])) {
            throw ValidationException::withMessages([
                'signup_token' => ['The signup session is invalid or has expired.'],
            ]);
        }

        return $payload;
    }

    private function defaultSignupPlan(): Plan
    {
        $plan = Plan::query()
            ->where('is_active', true)
            ->where('is_public', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->first();

        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan' => ['No public plan is available for signup.'],
            ]);
        }

        return $plan;
    }

    private function otpCode(): string
    {
        $fixed = (string) config('platform.subscriber_auth.otp_fixed_code', '');

        if ($fixed !== '') {
            return $fixed;
        }

        return (string) random_int(100000, 999999);
    }

    private function otpTtlMinutes(): int
    {
        return max(1, (int) config('platform.subscriber_auth.otp_ttl_minutes', 10));
    }

    private function sessionTtlMinutes(): int
    {
        return max(1, (int) config('platform.subscriber_auth.signup_ttl_minutes', 30));
    }
}
