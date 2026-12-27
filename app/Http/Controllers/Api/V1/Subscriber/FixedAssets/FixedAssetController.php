<?php

namespace App\Http\Controllers\Api\V1\Subscriber\FixedAssets;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\FixedAssets\CancelFixedAssetActionRequest;
use App\Http\Requests\Api\V1\Subscriber\FixedAssets\DepreciationMonthRequest;
use App\Http\Requests\Api\V1\Subscriber\FixedAssets\DisposeFixedAssetRequest;
use App\Http\Requests\Api\V1\Subscriber\FixedAssets\IndexFixedAssetRequest;
use App\Http\Requests\Api\V1\Subscriber\FixedAssets\StoreFixedAssetRequest;
use App\Http\Requests\Api\V1\Subscriber\FixedAssets\VoidFixedAssetRequest;
use App\Http\Resources\Api\V1\Subscriber\DepreciationRunResource;
use App\Http\Resources\Api\V1\Subscriber\FixedAssetResource;
use App\Models\Subscriber\DepreciationRun;
use App\Models\Subscriber\FixedAsset;
use App\Models\User;
use App\Services\Subscriber\FixedAssetService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FixedAssetController extends Controller
{
    public function __construct(private FixedAssetService $fixedAssetService) {}

    public function index(IndexFixedAssetRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->fixedAssetService->index($user, $request->validated());

        return ApiResponse::success('Fixed assets retrieved successfully.', [
            'assets' => FixedAssetResource::collection($result['assets'])->resolve(),
            'totals' => $result['totals'],
            'depreciated_through' => $result['depreciated_through'],
        ]);
    }

    public function store(StoreFixedAssetRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $asset = $this->fixedAssetService->create($user, $request->validated());

        return ApiResponse::success(
            'Fixed asset recorded successfully.',
            ['asset' => (new FixedAssetResource($asset))->resolve()],
            status: 201,
        );
    }

    public function void(VoidFixedAssetRequest $request, FixedAsset $fixedAsset): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $asset = $this->fixedAssetService->void($user, $fixedAsset, (string) $request->validated('reason'));

        return ApiResponse::success('Fixed asset voided successfully.', ['asset' => (new FixedAssetResource($asset))->resolve()]);
    }

    public function dispose(DisposeFixedAssetRequest $request, FixedAsset $fixedAsset): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $asset = $this->fixedAssetService->dispose($user, $fixedAsset, $request->validated());

        return ApiResponse::success('Fixed asset disposed successfully.', ['asset' => (new FixedAssetResource($asset))->resolve()]);
    }

    public function cancelDisposal(CancelFixedAssetActionRequest $request, FixedAsset $fixedAsset): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $asset = $this->fixedAssetService->cancelDisposal($user, $fixedAsset, $request->validated('reason'));

        return ApiResponse::success('Fixed asset disposal cancelled successfully.', ['asset' => (new FixedAssetResource($asset))->resolve()]);
    }

    public function depreciation(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->fixedAssetService->runs($user);

        return ApiResponse::success('Depreciation runs retrieved successfully.', [
            'runs' => DepreciationRunResource::collection($result['runs'])->resolve(),
            'depreciated_through' => $result['depreciated_through'],
        ]);
    }

    public function previewDepreciation(DepreciationMonthRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Depreciation preview retrieved successfully.',
            $this->fixedAssetService->preview($user, (string) $request->validated('month')),
        );
    }

    public function storeDepreciation(DepreciationMonthRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $run = $this->fixedAssetService->record($user, (string) $request->validated('month'));

        return ApiResponse::success(
            'Depreciation recorded successfully.',
            ['run' => (new DepreciationRunResource($run))->resolve()],
            status: 201,
        );
    }

    public function cancelDepreciation(CancelFixedAssetActionRequest $request, DepreciationRun $depreciationRun): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $run = $this->fixedAssetService->cancelRun($user, $depreciationRun, $request->validated('reason'));

        return ApiResponse::success('Depreciation run cancelled successfully.', ['run' => (new DepreciationRunResource($run))->resolve()]);
    }
}
