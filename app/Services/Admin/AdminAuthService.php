<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

class AdminAuthService
{
    private const TOKEN_NAME = 'admin-api';

    private const TOKEN_ABILITIES = ['admin'];

    private const CHALLENGE_CACHE_PREFIX = 'admin_2fa_challenge:';

    /**
     * Step 1: validate credentials and issue a short-lived 2FA challenge.
     *
     * @return array{requires_two_factor: bool, challenge_token: string, expires_at: string}
     */
    public function login(
        string $email,
        string $password,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $admin = Admin::query()->where('email', $email)->first();

        if ($admin === null || ! Hash::check($password, $admin->password)) {
            $this->audit(null, 'admin.login_failed', $ipAddress, $userAgent, [
                'email' => $email,
            ]);

            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! $admin->isActive()) {
            $this->audit($admin, 'admin.login_blocked_inactive', $ipAddress, $userAgent);

            throw ValidationException::withMessages([
                'email' => ['This admin account is inactive.'],
            ]);
        }

        $ttlMinutes = max(1, (int) config('platform.admin_2fa.challenge_ttl_minutes', 10));
        $challengeToken = Str::random(64);
        $expiresAt = now()->addMinutes($ttlMinutes);

        Cache::put(
            self::CHALLENGE_CACHE_PREFIX.$challengeToken,
            [
                'admin_id' => $admin->id,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
            ],
            $expiresAt,
        );

        $this->audit($admin, 'admin.login_challenge_issued', $ipAddress, $userAgent, [
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        return [
            'requires_two_factor' => true,
            'challenge_token' => $challengeToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    /**
     * Step 2: verify 2FA code and issue the Sanctum access token.
     *
     * @return array{token: string, token_type: string, expires_at: string|null, admin: Admin}
     */
    public function verifyTwoFactor(
        string $challengeToken,
        string $code,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $cacheKey = self::CHALLENGE_CACHE_PREFIX.$challengeToken;
        $payload = Cache::get($cacheKey);

        if (! is_array($payload) || ! isset($payload['admin_id'])) {
            throw ValidationException::withMessages([
                'challenge_token' => ['The two-factor challenge is invalid or has expired.'],
            ]);
        }

        /** @var Admin|null $admin */
        $admin = Admin::query()->find($payload['admin_id']);

        if ($admin === null || ! $admin->isActive()) {
            Cache::forget($cacheKey);

            throw ValidationException::withMessages([
                'challenge_token' => ['The two-factor challenge is invalid or has expired.'],
            ]);
        }

        if (! $this->isValidTwoFactorCode($code)) {
            $this->audit($admin, 'admin.two_factor_failed', $ipAddress, $userAgent);

            throw ValidationException::withMessages([
                'code' => ['The two-factor code is invalid.'],
            ]);
        }

        Cache::forget($cacheKey);

        $admin->forceFill([
            'last_login_at' => now(),
            'two_factor_confirmed_at' => $admin->two_factor_confirmed_at ?? now(),
        ])->save();

        $accessToken = $this->issueToken($admin);

        $this->audit($admin, 'admin.login_succeeded', $ipAddress, $userAgent, [
            'token_name' => self::TOKEN_NAME,
            'via' => 'two_factor',
        ]);

        return [
            'token' => $accessToken->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $accessToken->accessToken->expires_at?->toIso8601String(),
            'admin' => $admin->fresh() ?? $admin,
        ];
    }

    public function logout(Admin $admin): void
    {
        $token = $admin->currentAccessToken();

        if ($token !== null && method_exists($token, 'delete')) {
            $token->delete();
        }

        $this->audit($admin, 'admin.logout');
    }

    private function isValidTwoFactorCode(string $code): bool
    {
        $fixedCode = (string) config('platform.admin_2fa.fixed_code', '000000');

        return hash_equals($fixedCode, $code);
    }

    private function issueToken(Admin $admin): NewAccessToken
    {
        $expiresAt = now()->addMinutes((int) config('sanctum.expiration', 480));

        return $admin->createToken(
            self::TOKEN_NAME,
            self::TOKEN_ABILITIES,
            $expiresAt,
        );
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function audit(
        ?Admin $admin,
        string $action,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?array $meta = null,
    ): void {
        PlatformAuditLog::query()->create([
            'admin_id' => $admin?->id,
            'action' => $action,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
