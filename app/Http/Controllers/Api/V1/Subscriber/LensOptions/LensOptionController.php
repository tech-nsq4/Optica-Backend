<?php

namespace App\Http\Controllers\Api\V1\Subscriber\LensOptions;

use App\Enums\Subscriber\LensOptionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\LensOptions\IndexLensOptionRequest;
use App\Http\Requests\Api\V1\Subscriber\LensOptions\StoreLensOptionRequest;
use App\Http\Requests\Api\V1\Subscriber\LensOptions\UpdateLensOptionRequest;
use App\Http\Resources\Api\V1\Subscriber\LensOptionResource;
use App\Models\Subscriber\LensOption;
use App\Models\User;
use App\Services\Subscriber\LensOptionService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LensOptionController extends Controller
{
    public function __construct(private LensOptionService $lensOptionService) {}

    public function index(IndexLensOptionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $options = $this->lensOptionService->list($user, $request->validated());

        return ApiResponse::success(
            'Lens options retrieved successfully.',
            [
                'lens_types' => LensOptionResource::collection(
                    $options->where('kind', LensOptionKind::LensType)->values(),
                )->resolve(),
                'coatings' => LensOptionResource::collection(
                    $options->where('kind', LensOptionKind::Coating)->values(),
                )->resolve(),
            ],
        );
    }

    public function store(StoreLensOptionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $option = $this->lensOptionService->create($user, $request->validated());

        return ApiResponse::success(
            'Lens option created successfully.',
            ['lens_option' => (new LensOptionResource($option))->resolve()],
            status: 201,
        );
    }

    public function update(UpdateLensOptionRequest $request, LensOption $lensOption): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $option = $this->lensOptionService->update($user, $lensOption, $request->validated());

        return ApiResponse::success(
            'Lens option updated successfully.',
            ['lens_option' => (new LensOptionResource($option))->resolve()],
        );
    }

    public function destroy(Request $request, LensOption $lensOption): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->lensOptionService->delete($user, $lensOption);

        return ApiResponse::success('Lens option deleted successfully.');
    }
}
