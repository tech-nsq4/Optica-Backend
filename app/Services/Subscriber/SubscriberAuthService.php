<?php

namespace App\Services\Subscriber;

use App\Models\User;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

class SubscriberAuthService
{
    private const TOKEN_NAME = 'subscriber-api';

    private const TOKEN_ABILITIES = ['subscriber'];

    private const OTP_CACHE_PREFIX = 'subscriber_password_otp:';

    private const RESET_CACHE_PREFIX = 'subscriber_password_reset:';

    private const LOGIN_RATE_PREFIX = 'subscriber-login:';

    /**
     * @return array{token: string, token_type: string, expires_at: string|null, user: User, must_change_password: bool}
     */
    public function login(
        string $identifier,
        string $password,
        bool $remember = false,
        ?string $slug = null,
        string $errorField = 'phone',
    ): array {
        $rateKey = mb_strtolower($identifier);

        $this->ensureLoginIsNotLocked($rateKey, $errorField);

        $user = $this->findUserForLogin($identifier, $slug);

        if ($user === null || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($this->loginRateKey($rateKey), 15 * 60);

            throw ValidationException::withMessages([
                $errorField => [$errorField === 'phone' ? 'The phone or password is incorrect.' : 'The login or password is incorrect.'],
            ]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                $errorField => ['Your account is suspended. Contact your shop manager.'],
            ]);
        }

        if (! $user->subscriberAllowsLogin()) {
            throw ValidationException::withMessages([
                $errorField => ['This shop account is inactive.'],
            ]);
        }

        RateLimiter::clear($this->loginRateKey($rateKey));

        app(RoleService::class)->ensureUserAccess($user);

        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        $accessToken = $this->issueToken($user, $remember);

        return [
            'token' => $accessToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $accessToken->accessToken->expires_at?->toIso8601String(),
            'user' => $user->fresh(['subscriber', 'defaultBranch', 'role.limits', 'permissionOverrides']) ?? $user,
            'must_change_password' => (bool) $user->must_change_password,
        ];
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }
    }

    /**
     * @return array{token: string, token_type: string, expires_at: string|null, must_change_password: bool, user: User}
     */
    public function issueSession(User $user, bool $remember = false): array
    {
        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        $accessToken = $this->issueToken($user, $remember);

        return [
            'token' => $accessToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $accessToken->accessToken->expires_at?->toIso8601String(),
            'must_change_password' => (bool) $user->must_change_password,
            'user' => $user->fresh(['subscriber', 'defaultBranch']) ?? $user,
        ];
    }

    /**
     * Always returns a generic success payload so callers cannot probe phone existence.
     *
     * @return array{sent: bool, expires_at: string|null}
     */
    public function requestPasswordOtp(string $phone, ?string $slug = null): array
    {
        $user = $this->findUserForAuth($phone, $slug);

        if ($user === null || ! $user->isActive() || ! $user->subscriberAllowsLogin()) {
            return [
                'sent' => true,
                'expires_at' => now()->addMinutes($this->otpTtlMinutes())->toIso8601String(),
            ];
        }

        $code = $this->otpCode();
        $expiresAt = now()->addMinutes($this->otpTtlMinutes());

        Cache::put(
            $this->otpCacheKey($phone, $user->subscriber_id),
            [
                'user_id' => $user->id,
                'code_hash' => Hash::make($code),
            ],
            $expiresAt,
        );

        return [
            'sent' => true,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * @return array{reset_token: string, expires_at: string}
     */
    public function verifyPasswordOtp(string $phone, string $code, ?string $slug = null): array
    {
        $user = $this->findUserForAuth($phone, $slug);

        if ($user === null) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid.'],
            ]);
        }

        $cacheKey = $this->otpCacheKey($phone, $user->subscriber_id);
        $payload = Cache::get($cacheKey);

        if (! is_array($payload) || ! isset($payload['user_id'], $payload['code_hash'])) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid.'],
            ]);
        }

        if ((int) $payload['user_id'] !== (int) $user->id || ! Hash::check($code, $payload['code_hash'])) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid.'],
            ]);
        }

        Cache::forget($cacheKey);

        $resetToken = Str::random(64);
        $expiresAt = now()->addMinutes($this->resetTtlMinutes());

        Cache::put(
            self::RESET_CACHE_PREFIX.$resetToken,
            ['user_id' => $user->id],
            $expiresAt,
        );

        return [
            'reset_token' => $resetToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public function resetPassword(string $resetToken, string $password): User
    {
        $cacheKey = self::RESET_CACHE_PREFIX.$resetToken;
        $payload = Cache::get($cacheKey);

        if (! is_array($payload) || ! isset($payload['user_id'])) {
            throw ValidationException::withMessages([
                'token' => ['The password reset token is invalid or has expired.'],
            ]);
        }

        /** @var User|null $user */
        $user = User::query()->find($payload['user_id']);

        if ($user === null || ! $user->isActive()) {
            Cache::forget($cacheKey);

            throw ValidationException::withMessages([
                'token' => ['The password reset token is invalid or has expired.'],
            ]);
        }

        Cache::forget($cacheKey);

        $user->forceFill([
            'password' => $password,
            'must_change_password' => false,
        ])->save();

        $user->tokens()->delete();

        return $user->fresh(['subscriber', 'defaultBranch']) ?? $user;
    }

    public function changePassword(User $user, string $currentPassword, string $password): User
    {
        if (! Hash::check($currentPassword, (string) $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->forceFill([
            'password' => $password,
            'must_change_password' => false,
        ])->save();

        $currentToken = $user->currentAccessToken();
        $tokens = $user->tokens();

        if ($currentToken !== null && isset($currentToken->id)) {
            $tokens->where('id', '!=', $currentToken->id);
        }

        $tokens->delete();

        return $user->fresh(['subscriber', 'defaultBranch', 'role.limits', 'permissionOverrides']) ?? $user;
    }

    private function findUserForAuth(string $phone, ?string $slug): ?User
    {
        $query = User::query()
            ->with('subscriber')
            ->where('phone', $phone);

        if (filled($slug)) {
            $query->whereHas('subscriber', function ($subscriberQuery) use ($slug): void {
                $subscriberQuery->where('slug', $slug);
            });
        }

        $users = $query->get();

        if ($users->count() === 1) {
            return $users->first();
        }

        // Same phone can exist across shops; without slug we refuse to guess.
        return null;
    }

    /**
     * Resolve the user by Saudi mobile, email, or username (in that order of detection).
     */
    private function findUserForLogin(string $identifier, ?string $slug): ?User
    {
        $phone = PhoneNormalizer::saudiMobile($identifier);

        if ($phone !== null && preg_match('/^5\d{8}$/', $phone) === 1 && preg_match('/[a-z@]/i', $identifier) !== 1) {
            return $this->findUserForAuth($phone, $slug);
        }

        $column = str_contains($identifier, '@') ? 'email' : 'username';

        $query = User::query()
            ->with('subscriber')
            ->whereRaw('LOWER('.$column.') = ?', [mb_strtolower($identifier)]);

        if (filled($slug)) {
            $query->whereHas('subscriber', function ($subscriberQuery) use ($slug): void {
                $subscriberQuery->where('slug', $slug);
            });
        }

        $users = $query->get();

        return $users->count() === 1 ? $users->first() : null;
    }

    private function ensureLoginIsNotLocked(string $rateKey, string $errorField = 'phone'): void
    {
        if (RateLimiter::tooManyAttempts($this->loginRateKey($rateKey), 5)) {
            $seconds = RateLimiter::availableIn($this->loginRateKey($rateKey));

            throw ValidationException::withMessages([
                $errorField => ['Too many login attempts. Try again in '.$seconds.' seconds.'],
            ]);
        }
    }

    private function loginRateKey(string $phone): string
    {
        return self::LOGIN_RATE_PREFIX.$phone;
    }

    private function otpCacheKey(string $phone, int $subscriberId): string
    {
        return self::OTP_CACHE_PREFIX.$subscriberId.':'.$phone;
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

    private function resetTtlMinutes(): int
    {
        return max(1, (int) config('platform.subscriber_auth.reset_ttl_minutes', 10));
    }

    private function issueToken(User $user, bool $remember): NewAccessToken
    {
        $minutes = $remember
            ? (int) config('platform.subscriber_auth.remember_token_ttl_minutes', 60 * 24 * 30)
            : (int) config('sanctum.expiration', 480);

        $expiresAt = now()->addMinutes(max(1, $minutes));

        return $user->createToken(
            self::TOKEN_NAME,
            self::TOKEN_ABILITIES,
            $expiresAt,
        );
    }
}
