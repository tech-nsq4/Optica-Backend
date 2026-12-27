<?php

namespace App\Http\Controllers\Api\V1\Subscriber\FollowUps;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\FollowUps\CloseFollowUpRequest;
use App\Http\Requests\Api\V1\Subscriber\FollowUps\IndexFollowUpRequest;
use App\Http\Requests\Api\V1\Subscriber\FollowUps\StartFollowUpSaleRequest;
use App\Http\Resources\Api\V1\Subscriber\ExamFollowUpResource;
use App\Http\Resources\Api\V1\Subscriber\SaleHoldResource;
use App\Models\Subscriber\ExamFollowUp;
use App\Models\User;
use App\Services\Subscriber\FollowUpService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class FollowUpController extends Controller
{
    public function __construct(private FollowUpService $followUpService) {}

    public function index(IndexFollowUpRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->followUpService->list($user, $request->validated());
        $paginator = $result['paginator'];

        return ApiResponse::success(
            'Follow-ups retrieved successfully.',
            [
                'follow_ups' => ExamFollowUpResource::collection($paginator->getCollection())->resolve(),
                'kpis' => $result['kpis'],
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function close(CloseFollowUpRequest $request, ExamFollowUp $followUp): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $closed = $this->followUpService->close($user, $followUp, $request->validated());

        return ApiResponse::success(
            'Follow-up closed successfully.',
            ['follow_up' => (new ExamFollowUpResource($closed))->resolve()],
        );
    }

    public function startSale(StartFollowUpSaleRequest $request, ExamFollowUp $followUp): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->followUpService->startSale($user, $followUp);

        return ApiResponse::success(
            $result['resumed']
                ? 'Sale cart resumed successfully.'
                : 'Sale cart started successfully.',
            [
                'follow_up' => (new ExamFollowUpResource($result['follow_up']))->resolve(),
                'hold' => (new SaleHoldResource($result['hold']))->resolve(),
                'resumed' => $result['resumed'],
            ],
        );
    }
}
