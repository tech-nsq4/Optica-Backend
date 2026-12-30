<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Insurance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Insurance\IndexClaimRequest;
use App\Http\Requests\Api\V1\Subscriber\Insurance\RecordClaimPaymentRequest;
use App\Http\Resources\Api\V1\Subscriber\ClaimResource;
use App\Models\Subscriber\Claim;
use App\Models\User;
use App\Services\Subscriber\InsuranceClaimService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ClaimController extends Controller
{
    public function __construct(private InsuranceClaimService $insuranceClaimService) {}

    public function index(IndexClaimRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $paginator = $this->insuranceClaimService->list($user, $request->validated());

        return ApiResponse::success(
            'Claims retrieved successfully.',
            [
                'claims' => ClaimResource::collection($paginator->getCollection())->resolve(),
                'status_counts' => $this->insuranceClaimService->statusCounts($user, $request->validated()),
                'stats' => $this->insuranceClaimService->stats($user, $request->validated()),
            ],
            [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        );
    }

    public function submit(Claim $claim): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $claim = $this->insuranceClaimService->submit($user, $claim);

        return ApiResponse::success(
            'Claim submitted successfully.',
            ['claim' => (new ClaimResource($claim))->resolve()],
        );
    }

    public function submitDrafts(): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $result = $this->insuranceClaimService->submitDrafts($user);

        return ApiResponse::success(
            $result['failures'] === []
                ? 'Draft claims submitted successfully.'
                : 'Some draft claims could not be submitted.',
            [
                'submitted' => $result['submitted'],
                'failed' => count($result['failures']),
                'failures' => $result['failures'],
                'claims' => ClaimResource::collection(collect($result['claims']))->resolve(),
            ],
        );
    }

    public function payment(RecordClaimPaymentRequest $request, Claim $claim): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $claim = $this->insuranceClaimService->recordPayment($user, $claim, $request->validated());

        return ApiResponse::success(
            'Claim payment recorded successfully.',
            ['claim' => (new ClaimResource($claim))->resolve()],
        );
    }

    public function writeOff(Claim $claim): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $claim = $this->insuranceClaimService->writeOffToCustomer($user, $claim);

        return ApiResponse::success(
            'Claim written off to customer successfully.',
            ['claim' => (new ClaimResource($claim))->resolve()],
        );
    }
}
