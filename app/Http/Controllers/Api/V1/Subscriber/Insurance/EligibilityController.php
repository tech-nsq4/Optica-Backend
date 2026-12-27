<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Insurance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Insurance\CheckEligibilityRequest;
use App\Http\Resources\Api\V1\Subscriber\ClaimResource;
use App\Models\Subscriber\Claim;
use App\Models\Subscriber\Customer;
use App\Models\User;
use App\Services\Subscriber\InsuranceClaimService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EligibilityController extends Controller
{
    public function __construct(private InsuranceClaimService $insuranceClaimService) {}

    public function store(CheckEligibilityRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->insuranceClaimService->checkEligibility($user, $request->validated());

        return $this->eligibilityResponse($result);
    }

    public function forCustomer(Request $request, Customer $customer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ((int) $customer->subscriber_id !== (int) $user->subscriber_id || $customer->archived_at !== null) {
            abort(404);
        }

        $data = $request->validate([
            'branch_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $result = $this->insuranceClaimService->checkEligibility($user, [
            'customer_id' => $customer->id,
            'branch_id' => $data['branch_id'] ?? null,
        ]);

        return $this->eligibilityResponse($result);
    }

    /**
     * @param  array{claim: Claim, eligibility: array<string, mixed>}  $result
     */
    private function eligibilityResponse(array $result): JsonResponse
    {
        return ApiResponse::success(
            'Eligibility checked successfully.',
            [
                'eligibility' => $result['eligibility'],
                'claim' => (new ClaimResource($result['claim']))->resolve(),
            ],
        );
    }
}
