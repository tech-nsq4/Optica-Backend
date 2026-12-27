<?php

namespace App\Http\Controllers\Api\V1\Admin\Locations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Locations\IndexAreaRequest;
use App\Http\Requests\Api\V1\Admin\Locations\StoreAreaRequest;
use App\Http\Requests\Api\V1\Admin\Locations\UpdateAreaRequest;
use App\Http\Resources\Api\V1\Admin\AreaResource;
use App\Models\Shared\Area;
use App\Services\Admin\AreaService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class AreaController extends Controller
{
    public function __construct(private AreaService $areaService) {}

    public function index(IndexAreaRequest $request): JsonResponse
    {
        $areas = $this->areaService->list($request->validated());

        return ApiResponse::success(
            'Areas retrieved successfully.',
            ['areas' => AreaResource::collection($areas)->resolve()],
        );
    }

    public function store(StoreAreaRequest $request): JsonResponse
    {
        $area = $this->areaService->create($request->validated());

        return ApiResponse::success(
            'Area created successfully.',
            ['area' => (new AreaResource($area))->resolve()],
            status: 201,
        );
    }

    public function show(Area $area): JsonResponse
    {
        $area = $this->areaService->show($area);

        return ApiResponse::success(
            'Area retrieved successfully.',
            ['area' => (new AreaResource($area))->resolve()],
        );
    }

    public function update(UpdateAreaRequest $request, Area $area): JsonResponse
    {
        $area = $this->areaService->update($area, $request->validated());

        return ApiResponse::success(
            'Area updated successfully.',
            ['area' => (new AreaResource($area))->resolve()],
        );
    }

    public function destroy(Area $area): JsonResponse
    {
        $this->areaService->delete($area);

        return ApiResponse::success('Area deleted successfully.');
    }
}
