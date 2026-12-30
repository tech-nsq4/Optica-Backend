<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Orders;

use App\Enums\Subscriber\OrderStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Orders\DeliverOrderRequest;
use App\Http\Requests\Api\V1\Subscriber\Orders\IndexOrderRequest;
use App\Http\Requests\Api\V1\Subscriber\Orders\NotifyOrderRequest;
use App\Http\Requests\Api\V1\Subscriber\Orders\UpdateOrderStageRequest;
use App\Http\Resources\Api\V1\Subscriber\OrderBoardCardResource;
use App\Http\Resources\Api\V1\Subscriber\OrderResource;
use App\Models\Subscriber\Order;
use App\Models\User;
use App\Services\Subscriber\OrderService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    public function __construct(private OrderService $orderService) {}

    public function index(IndexOrderRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $board = $this->orderService->board($user, $request->validated());

        $columns = [];
        foreach (OrderStage::boardStages() as $stage) {
            $columns[$stage->value] = [
                'stage' => $stage->value,
                'label' => $stage->labelAr(),
                'count' => $board['counts'][$stage->value],
                'orders' => OrderBoardCardResource::collection(
                    collect($board['columns'][$stage->value]),
                )->resolve(),
            ];
        }

        return ApiResponse::success(
            'Orders board retrieved successfully.',
            [
                'columns' => $columns,
            ],
            [
                'late_count' => $board['late_count'],
                'due_today_count' => $board['due_today_count'],
            ],
        );
    }

    public function show(Order $order): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $order = $this->orderService->findForSubscriber($user, $order);

        return ApiResponse::success(
            'Order retrieved successfully.',
            ['order' => (new OrderResource($order))->resolve()],
        );
    }

    public function updateStage(UpdateOrderStageRequest $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $order = $this->orderService->updateStage($user, $order, $request->validated());

        return ApiResponse::success(
            'Order stage updated successfully.',
            ['order' => (new OrderResource($order))->resolve()],
        );
    }

    public function notify(NotifyOrderRequest $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $order = $this->orderService->notify($user, $order, $request->validated('message'));

        return ApiResponse::success(
            'Customer notified successfully.',
            ['order' => (new OrderResource($order))->resolve()],
        );
    }

    public function deliver(DeliverOrderRequest $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $order = $this->orderService->deliver($user, $order, $request->validated());

        return ApiResponse::success(
            'Order delivered successfully.',
            ['order' => (new OrderResource($order))->resolve()],
        );
    }
}
