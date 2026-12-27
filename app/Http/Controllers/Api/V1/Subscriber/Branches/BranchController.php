<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Branches;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Branches\StoreBranchRequest;
use App\Http\Requests\Api\V1\Subscriber\Branches\UpdateBranchRequest;
use App\Http\Resources\Api\V1\Subscriber\BranchResource;
use App\Models\Subscriber\Branch;
use App\Models\User;
use App\Services\Subscriber\BranchService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function __construct(private BranchService $branchService) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $branches = $this->branchService->list($user);

        return ApiResponse::success(
            'Branches retrieved successfully.',
            ['branches' => BranchResource::collection($branches)->resolve()],
        );
    }

    public function store(StoreBranchRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $branch = $this->branchService->create($user, $request->validated());

        return ApiResponse::success(
            'Branch created successfully.',
            ['branch' => (new BranchResource($branch))->resolve()],
            status: 201,
        );
    }

    public function show(Request $request, Branch $branch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $branch = $this->branchService->show($user, $branch);

        return ApiResponse::success(
            'Branch retrieved successfully.',
            ['branch' => (new BranchResource($branch))->resolve()],
        );
    }

    public function update(UpdateBranchRequest $request, Branch $branch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $branch = $this->branchService->update($user, $branch, $request->validated());

        return ApiResponse::success(
            'Branch updated successfully.',
            ['branch' => (new BranchResource($branch))->resolve()],
        );
    }
}
