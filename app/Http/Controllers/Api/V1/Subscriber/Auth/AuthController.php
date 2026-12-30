<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Auth\ChangePasswordRequest;
use App\Http\Requests\Api\V1\Subscriber\Auth\LoginSubscriberRequest;
use App\Http\Requests\Api\V1\Subscriber\Auth\RequestPasswordOtpRequest;
use App\Http\Requests\Api\V1\Subscriber\Auth\ResetPasswordRequest;
use App\Http\Requests\Api\V1\Subscriber\Auth\SelectWorkingBranchRequest;
use App\Http\Requests\Api\V1\Subscriber\Auth\VerifyPasswordOtpRequest;
use App\Http\Resources\Api\V1\Subscriber\UserResource;
use App\Models\User;
use App\Services\Subscriber\SubscriberAuthService;
use App\Services\Subscriber\WorkingBranchService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private SubscriberAuthService $subscriberAuthService,
        private WorkingBranchService $workingBranchService,
    ) {}

    public function login(LoginSubscriberRequest $request): JsonResponse
    {
        $identifier = $request->identifier();

        $result = $this->subscriberAuthService->login(
            identifier: $identifier['identifier'],
            password: $request->validated('password'),
            remember: (bool) $request->boolean('remember'),
            slug: $request->validated('slug'),
            errorField: $identifier['field'],
        );

        return ApiResponse::success('Logged in successfully.', [
            'token' => $result['token'],
            'token_type' => $result['token_type'],
            'expires_at' => $result['expires_at'],
            'must_change_password' => $result['must_change_password'],
            'user' => (new UserResource($result['user']))->resolve(),
            'branch_session' => $this->workingBranchService->state($result['user']),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->subscriberAuthService->logout($user);

        return ApiResponse::success('Logged out successfully.');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->loadMissing([
            'subscriber',
            'defaultBranch',
            'role.limits',
            'permissionOverrides',
        ]);

        return ApiResponse::success('Subscriber profile retrieved successfully.', [
            'user' => (new UserResource($user))->resolve(),
            'branch_session' => $this->workingBranchService->state($user),
        ]);
    }

    public function workingBranch(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success('Working branch retrieved successfully.', [
            'branch_session' => $this->workingBranchService->state($user),
        ]);
    }

    public function selectWorkingBranch(SelectWorkingBranchRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success('Working branch selected successfully.', [
            'branch_session' => $this->workingBranchService->select($user, (int) $request->validated('branch_id')),
        ]);
    }

    public function requestPasswordOtp(RequestPasswordOtpRequest $request): JsonResponse
    {
        $result = $this->subscriberAuthService->requestPasswordOtp(
            phone: $request->validated('phone'),
            slug: $request->validated('slug'),
        );

        return ApiResponse::success('If the phone is registered, a verification code has been sent.', $result);
    }

    public function verifyPasswordOtp(VerifyPasswordOtpRequest $request): JsonResponse
    {
        $result = $this->subscriberAuthService->verifyPasswordOtp(
            phone: $request->validated('phone'),
            code: $request->validated('code'),
            slug: $request->validated('slug'),
        );

        return ApiResponse::success('Verification successful.', $result);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $user = $this->subscriberAuthService->resetPassword(
            resetToken: $request->validated('token'),
            password: $request->validated('password'),
        );

        return ApiResponse::success('Password updated successfully.', [
            'user' => (new UserResource($user))->resolve(),
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user = $this->subscriberAuthService->changePassword(
            user: $user,
            currentPassword: $request->validated('current_password'),
            password: $request->validated('password'),
        );

        return ApiResponse::success('Password updated successfully.', [
            'must_change_password' => false,
            'user' => (new UserResource($user))->resolve(),
        ]);
    }
}
