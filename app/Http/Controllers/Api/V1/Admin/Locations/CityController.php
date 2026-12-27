<?php

namespace App\Http\Controllers\Api\V1\Admin\Locations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Locations\IndexCityRequest;
use App\Http\Requests\Api\V1\Admin\Locations\StoreCityRequest;
use App\Http\Requests\Api\V1\Admin\Locations\UpdateCityRequest;
use App\Http\Resources\Api\V1\Admin\CityResource;
use App\Models\Shared\City;
use App\Services\Admin\CityService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class CityController extends Controller
{
    public function __construct(private CityService $cityService) {}

    public function index(IndexCityRequest $request): JsonResponse
    {
        $cities = $this->cityService->list($request->validated());

        return ApiResponse::success(
            'Cities retrieved successfully.',
            ['cities' => CityResource::collection($cities)->resolve()],
        );
    }

    public function store(StoreCityRequest $request): JsonResponse
    {
        $city = $this->cityService->create($request->validated());

        return ApiResponse::success(
            'City created successfully.',
            ['city' => (new CityResource($city))->resolve()],
            status: 201,
        );
    }

    public function show(City $city): JsonResponse
    {
        $city = $this->cityService->show($city);

        return ApiResponse::success(
            'City retrieved successfully.',
            ['city' => (new CityResource($city))->resolve()],
        );
    }

    public function update(UpdateCityRequest $request, City $city): JsonResponse
    {
        $city = $this->cityService->update($city, $request->validated());

        return ApiResponse::success(
            'City updated successfully.',
            ['city' => (new CityResource($city))->resolve()],
        );
    }

    public function destroy(City $city): JsonResponse
    {
        $this->cityService->delete($city);

        return ApiResponse::success('City deleted successfully.');
    }
}
