<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Transfers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Transfers\IndexTransferRequest;
use App\Http\Requests\Api\V1\Subscriber\Transfers\ReceiveTransferRequest;
use App\Http\Requests\Api\V1\Subscriber\Transfers\StoreTransferRequest;
use App\Http\Resources\Api\V1\Subscriber\TransferResource;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\Transfer;
use App\Models\User;
use App\Services\Subscriber\TransferService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransferController extends Controller
{
    public function __construct(private TransferService $transferService) {}

    public function index(IndexTransferRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->transferService->list($user, $request->validated());
        $paginator = $result['paginator'];

        return ApiResponse::success(
            'Transfers retrieved successfully.',
            [
                'transfers' => TransferResource::collection($paginator->getCollection())->resolve(),
                'counts' => $result['counts'],
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function branches(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Transfer branches retrieved successfully.',
            ['branches' => $this->transferService->branches($user)->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
            ])->all()],
        );
    }

    public function store(StoreTransferRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $transfer = $this->transferService->create($user, $request->validated());

        return ApiResponse::success(
            'Transfer created successfully.',
            ['transfer' => (new TransferResource($transfer))->resolve()],
            status: 201,
        );
    }

    public function show(Transfer $transfer): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $transfer = $this->transferService->findForSubscriber($user, $transfer);

        return ApiResponse::success(
            'Transfer retrieved successfully.',
            ['transfer' => (new TransferResource($transfer))->resolve()],
        );
    }

    public function receive(ReceiveTransferRequest $request, Transfer $transfer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $transfer = $this->transferService->receive($user, $transfer, $request->validated());

        return ApiResponse::success(
            'Transfer received successfully.',
            ['transfer' => (new TransferResource($transfer))->resolve()],
        );
    }

    public function cancel(Transfer $transfer): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $transfer = $this->transferService->cancel($user, $transfer);

        return ApiResponse::success(
            'Transfer cancelled successfully.',
            ['transfer' => (new TransferResource($transfer))->resolve()],
        );
    }
}
