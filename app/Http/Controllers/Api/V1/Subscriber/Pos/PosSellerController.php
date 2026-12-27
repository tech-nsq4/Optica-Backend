<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Pos\IndexPosSellerRequest;
use App\Models\User;
use App\Services\Subscriber\SalesCommissionService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class PosSellerController extends Controller
{
    public function __construct(private SalesCommissionService $salesCommissionService) {}

    public function index(IndexPosSellerRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $branchId = $request->validated('branch_id') ?? $user->workingBranchId();

        if ($branchId === null) {
            throw ValidationException::withMessages([
                'branch_id' => ['Select a branch to list its sellers.'],
            ]);
        }

        $sellers = $this->salesCommissionService->sellersForBranch($user, (int) $branchId);

        return ApiResponse::success(
            'POS sellers retrieved successfully.',
            [
                'branch_id' => (int) $branchId,
                'default_salesperson_id' => $user->id,
                'sellers' => $sellers->map(fn (User $seller): array => [
                    'id' => $seller->id,
                    'name' => $seller->name,
                    'title' => $seller->title,
                    'role' => $seller->role?->key,
                    'is_current_user' => $seller->id === $user->id,
                ])->values()->all(),
            ],
        );
    }
}
