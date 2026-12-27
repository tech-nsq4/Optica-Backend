<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Insurance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Insurance\InsuranceReceivablesRequest;
use App\Models\User;
use App\Services\Subscriber\InsuranceReceivableService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ReceivableController extends Controller
{
    public function __construct(private InsuranceReceivableService $insuranceReceivableService) {}

    public function index(InsuranceReceivablesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Insurance receivables retrieved successfully.',
            $this->insuranceReceivableService->aging($user, $request->validated()),
        );
    }
}
