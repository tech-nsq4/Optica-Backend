<?php

namespace App\Http\Controllers\Api\V1\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Settings\IndexInsurerRequest;
use App\Http\Requests\Api\V1\Admin\Settings\StoreInsurerRequest;
use App\Http\Requests\Api\V1\Admin\Settings\UpdateInsurerRequest;
use App\Http\Resources\Api\V1\Admin\InsurerResource;
use App\Models\Shared\Insurer;
use App\Services\Admin\InsurerService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class InsurerController extends Controller
{
    public function __construct(private InsurerService $insurerService) {}

    public function index(IndexInsurerRequest $request): JsonResponse
    {
        $insurers = $this->insurerService->list($request->validated());

        return ApiResponse::success(
            'Insurers retrieved successfully.',
            [
                'insurers' => InsurerResource::collection($insurers)->resolve(),
            ],
        );
    }

    public function store(StoreInsurerRequest $request): JsonResponse
    {
        $insurer = $this->insurerService->create($request->validated());

        return ApiResponse::success(
            'Insurer created successfully.',
            ['insurer' => (new InsurerResource($insurer))->resolve()],
            status: 201,
        );
    }

    public function show(Insurer $insurer): JsonResponse
    {
        return ApiResponse::success(
            'Insurer retrieved successfully.',
            ['insurer' => (new InsurerResource($this->insurerService->show($insurer)))->resolve()],
        );
    }

    public function update(UpdateInsurerRequest $request, Insurer $insurer): JsonResponse
    {
        $insurer = $this->insurerService->update($insurer, $request->validated());

        return ApiResponse::success(
            'Insurer updated successfully.',
            ['insurer' => (new InsurerResource($insurer))->resolve()],
        );
    }

    public function destroy(Insurer $insurer): JsonResponse
    {
        $this->insurerService->delete($insurer);

        return ApiResponse::success('Insurer deleted successfully.');
    }
}
