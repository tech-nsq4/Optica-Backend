<?php

namespace App\Http\Controllers\Api\V1\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Auth\LoginAdminRequest;
use App\Http\Requests\Api\V1\Admin\Auth\TwoFactorAdminRequest;
use App\Http\Resources\Api\V1\Admin\AdminResource;
use App\Models\Admin\Admin;
use App\Services\Admin\AdminAuthService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private AdminAuthService $adminAuthService) {}

    public function login(LoginAdminRequest $request): JsonResponse
    {
        $result = $this->adminAuthService->login(
            email: $request->validated('email'),
            password: $request->validated('password'),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return ApiResponse::success('Two-factor authentication required.', $result);
    }

    public function twoFactor(TwoFactorAdminRequest $request): JsonResponse
    {
        $result = $this->adminAuthService->verifyTwoFactor(
            challengeToken: $request->validated('challenge_token'),
            code: $request->validated('code'),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return ApiResponse::success('Logged in successfully.', [
            'token' => $result['token'],
            'token_type' => $result['token_type'],
            'expires_at' => $result['expires_at'],
            'admin' => (new AdminResource($result['admin']))->resolve(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $this->adminAuthService->logout($admin);

        return ApiResponse::success('Logged out successfully.');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        return ApiResponse::success('Admin profile retrieved successfully.', [
            'admin' => (new AdminResource($admin))->resolve(),
        ]);
    }
}
