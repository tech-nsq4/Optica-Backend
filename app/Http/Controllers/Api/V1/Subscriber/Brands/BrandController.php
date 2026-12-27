<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Brands;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Brands\IndexBrandRequest;
use App\Http\Requests\Api\V1\Subscriber\Brands\StoreBrandRequest;
use App\Http\Requests\Api\V1\Subscriber\Brands\UpdateBrandRequest;
use App\Http\Resources\Api\V1\Subscriber\BrandResource;
use App\Models\Subscriber\Brand;
use App\Models\User;
use App\Services\Subscriber\BrandService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrandController extends Controller
{
    public function __construct(private BrandService $brandService) {}

    public function index(IndexBrandRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $brands = $this->brandService->list($user, $request->validated());

        return ApiResponse::success(
            'Brands retrieved successfully.',
            ['brands' => BrandResource::collection($brands)->resolve()],
        );
    }

    public function store(StoreBrandRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $brand = $this->brandService->create($user, $request->validated());

        return ApiResponse::success(
            'Brand created successfully.',
            ['brand' => (new BrandResource($brand))->resolve()],
            status: 201,
        );
    }

    public function show(Request $request, Brand $brand): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $brand = $this->brandService->show($user, $brand);

        return ApiResponse::success(
            'Brand retrieved successfully.',
            ['brand' => (new BrandResource($brand))->resolve()],
        );
    }

    public function update(UpdateBrandRequest $request, Brand $brand): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $brand = $this->brandService->update($user, $brand, $request->validated());

        return ApiResponse::success(
            'Brand updated successfully.',
            ['brand' => (new BrandResource($brand))->resolve()],
        );
    }

    public function destroy(Request $request, Brand $brand): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->brandService->delete($user, $brand);

        return ApiResponse::success('Brand deleted successfully.');
    }
}
