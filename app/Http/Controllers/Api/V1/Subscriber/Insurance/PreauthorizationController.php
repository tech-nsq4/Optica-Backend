<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Insurance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Insurance\IndexPreauthorizationRequest;
use App\Http\Requests\Api\V1\Subscriber\Insurance\RecordPreauthorizationResponseRequest;
use App\Http\Requests\Api\V1\Subscriber\Insurance\StorePreauthorizationRequest;
use App\Http\Resources\Api\V1\Subscriber\ClaimResource;
use App\Models\Subscriber\Claim;
use App\Models\User;
use App\Services\Subscriber\InsurancePreauthorizationService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PreauthorizationController extends Controller
{
    public function __construct(private InsurancePreauthorizationService $preauthorizationService) {}

    public function index(IndexPreauthorizationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Prior approvals retrieved successfully.',
            ['preauthorizations' => ClaimResource::collection($this->preauthorizationService->list($user, $request->validated()))->resolve()],
        );
    }

    public function store(StorePreauthorizationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $claim = $this->preauthorizationService->request($user, $request->validated());

        return ApiResponse::success(
            'Prior approval request created successfully.',
            ['claim' => (new ClaimResource($claim))->resolve()],
            status: 201,
        );
    }

    public function respond(RecordPreauthorizationResponseRequest $request, Claim $claim): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $claim = $this->preauthorizationService->recordResponse($user, $claim, $request->validated());

        return ApiResponse::success(
            'Insurer response recorded successfully.',
            ['claim' => (new ClaimResource($claim))->resolve()],
        );
    }
}
