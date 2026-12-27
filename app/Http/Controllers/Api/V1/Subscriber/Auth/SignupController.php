<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Auth\SignupAccountRequest;
use App\Http\Requests\Api\V1\Subscriber\Auth\SignupBranchRequest;
use App\Http\Requests\Api\V1\Subscriber\Auth\SignupOrganizationRequest;
use App\Http\Requests\Api\V1\Subscriber\Auth\SignupSlugAvailableRequest;
use App\Http\Resources\Api\V1\Subscriber\UserResource;
use App\Services\Subscriber\SubscriberSignupService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class SignupController extends Controller
{
    public function __construct(private SubscriberSignupService $subscriberSignupService) {}

    public function account(SignupAccountRequest $request): JsonResponse
    {
        if ($request->filled('challenge_token')) {
            $result = $this->subscriberSignupService->verifyAccount(
                challengeToken: $request->validated('challenge_token'),
                code: $request->validated('code'),
            );

            return ApiResponse::success('Phone verified successfully.', $result);
        }

        $result = $this->subscriberSignupService->startAccount(
            name: $request->validated('name'),
            phone: $request->validated('phone'),
            password: $request->validated('password'),
        );

        return ApiResponse::success('If the phone is valid, a verification code has been sent.', $result);
    }

    public function organization(SignupOrganizationRequest $request): JsonResponse
    {
        $result = $this->subscriberSignupService->saveOrganization(
            signupToken: $request->validated('signup_token'),
            organization: $request->safe()->except(['signup_token']),
        );

        return ApiResponse::success('Organization details saved.', $result);
    }

    public function branch(SignupBranchRequest $request): JsonResponse
    {
        $result = $this->subscriberSignupService->completeWithBranch(
            signupToken: $request->validated('signup_token'),
            branch: $request->safe()->except(['signup_token']),
        );

        $subscriber = $result['subscriber'];

        return ApiResponse::success('Shop account created successfully.', [
            'token' => $result['token'],
            'token_type' => $result['token_type'],
            'expires_at' => $result['expires_at'],
            'must_change_password' => $result['must_change_password'],
            'user' => (new UserResource($result['user']))->resolve(),
            'subscriber' => [
                'id' => $subscriber->id,
                'name' => $subscriber->name,
                'slug' => $subscriber->slug,
                'status' => $subscriber->status?->value,
                'trial_ends_at' => $subscriber->trial_ends_at?->toIso8601String(),
                'cr_number' => $subscriber->cr_number,
                'vat_number' => $subscriber->vat_number,
            ],
        ]);
    }

    public function slugAvailable(SignupSlugAvailableRequest $request): JsonResponse
    {
        $result = $this->subscriberSignupService->slugAvailability(
            slug: $request->validated('slug'),
        );

        return ApiResponse::success('Slug availability checked.', $result);
    }
}
