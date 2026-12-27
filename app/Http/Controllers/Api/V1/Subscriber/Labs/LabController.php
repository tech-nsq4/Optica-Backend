<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Labs;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Labs\IndexLabRequest;
use App\Http\Requests\Api\V1\Subscriber\Labs\StoreLabRequest;
use App\Http\Requests\Api\V1\Subscriber\Labs\UpdateLabRequest;
use App\Http\Resources\Api\V1\Subscriber\LabResource;
use App\Models\Subscriber\Lab;
use App\Models\User;
use App\Services\Subscriber\LabService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LabController extends Controller
{
    public function __construct(private LabService $labService) {}

    public function index(IndexLabRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $labs = $this->labService->list($user, $request->validated());

        return ApiResponse::success(
            'Labs retrieved successfully.',
            ['labs' => LabResource::collection($labs)->resolve()],
        );
    }

    public function store(StoreLabRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $lab = $this->labService->create($user, $request->validated());

        return ApiResponse::success(
            'Lab created successfully.',
            ['lab' => (new LabResource($lab))->resolve()],
            status: 201,
        );
    }

    public function show(Request $request, Lab $lab): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $lab = $this->labService->show($user, $lab);

        return ApiResponse::success(
            'Lab retrieved successfully.',
            ['lab' => (new LabResource($lab))->resolve()],
        );
    }

    public function update(UpdateLabRequest $request, Lab $lab): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $lab = $this->labService->update($user, $lab, $request->validated());

        return ApiResponse::success(
            'Lab updated successfully.',
            ['lab' => (new LabResource($lab))->resolve()],
        );
    }

    public function destroy(Request $request, Lab $lab): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->labService->delete($user, $lab);

        return ApiResponse::success('Lab deleted successfully.');
    }
}
