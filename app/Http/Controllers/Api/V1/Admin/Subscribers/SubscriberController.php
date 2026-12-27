<?php

namespace App\Http\Controllers\Api\V1\Admin\Subscribers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Subscribers\ChangeSubscriberPlanRequest;
use App\Http\Requests\Api\V1\Admin\Subscribers\ChangeSubscriberStatusRequest;
use App\Http\Requests\Api\V1\Admin\Subscribers\ExportSubscriberRequest;
use App\Http\Requests\Api\V1\Admin\Subscribers\ImpersonateSubscriberRequest;
use App\Http\Requests\Api\V1\Admin\Subscribers\IndexSubscriberRequest;
use App\Http\Requests\Api\V1\Admin\Subscribers\OwnerResetSubscriberRequest;
use App\Http\Requests\Api\V1\Admin\Subscribers\StoreSubscriberCreditRequest;
use App\Http\Requests\Api\V1\Admin\Subscribers\StoreSubscriberRequest;
use App\Http\Requests\Api\V1\Admin\Subscribers\UpdateSubscriberRequest;
use App\Http\Resources\Api\V1\Admin\PlatformAuditLogResource;
use App\Http\Resources\Api\V1\Admin\PlatformCreditResource;
use App\Http\Resources\Api\V1\Admin\SubscriberResource;
use App\Http\Resources\Api\V1\Subscriber\UserResource;
use App\Models\Admin\Admin;
use App\Models\Subscriber\Subscriber;
use App\Services\Admin\SubscriberService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriberController extends Controller
{
    public function __construct(private SubscriberService $subscriberService) {}

    public function index(IndexSubscriberRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $subscribers = $this->subscriberService->list($filters);

        return ApiResponse::success(
            'Subscribers retrieved successfully.',
            [
                'subscribers' => SubscriberResource::collection($subscribers)->resolve(),
            ],
            [
                'current_page' => $subscribers->currentPage(),
                'per_page' => $subscribers->perPage(),
                'total' => $subscribers->total(),
                'last_page' => $subscribers->lastPage(),
                'status_counts' => $this->subscriberService->statusCounts($filters),
            ],
        );
    }

    public function export(ExportSubscriberRequest $request): StreamedResponse
    {
        return $this->subscriberService->export($request->validated());
    }

    public function store(StoreSubscriberRequest $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $subscriber = $this->subscriberService->create($request->validated(), $admin);

        return ApiResponse::success(
            'Subscriber created successfully.',
            ['subscriber' => (new SubscriberResource($subscriber))->resolve()],
            status: 201,
        );
    }

    public function show(Subscriber $subscriber): JsonResponse
    {
        $subscriber = $this->subscriberService->show($subscriber);

        return ApiResponse::success(
            'Subscriber retrieved successfully.',
            ['subscriber' => (new SubscriberResource($subscriber))->resolve()],
        );
    }

    public function update(UpdateSubscriberRequest $request, Subscriber $subscriber): JsonResponse
    {
        $subscriber = $this->subscriberService->update($subscriber, $request->validated());

        return ApiResponse::success(
            'Subscriber updated successfully.',
            ['subscriber' => (new SubscriberResource($subscriber))->resolve()],
        );
    }

    public function changeStatus(ChangeSubscriberStatusRequest $request, Subscriber $subscriber): JsonResponse
    {
        $subscriber = $this->subscriberService->changeStatus($subscriber, $request->validated());

        return ApiResponse::success(
            'Subscriber status updated successfully.',
            ['subscriber' => (new SubscriberResource($subscriber))->resolve()],
        );
    }

    public function changePlan(ChangeSubscriberPlanRequest $request, Subscriber $subscriber): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $result = $this->subscriberService->changePlan(
            $subscriber,
            $request->validated(),
            $admin,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Subscriber plan updated successfully.',
            [
                'subscriber' => (new SubscriberResource($result['subscriber']))->resolve(),
                'effective' => $result['effective'],
            ],
        );
    }

    public function impersonate(ImpersonateSubscriberRequest $request, Subscriber $subscriber): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $result = $this->subscriberService->impersonate(
            $subscriber,
            $request->validated(),
            $admin,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Impersonation session created successfully.',
            [
                'token' => $result['token'],
                'token_type' => $result['token_type'],
                'mode' => $result['mode'],
                'expires_at' => $result['expires_at'],
                'user' => (new UserResource($result['user']))->resolve(),
                'subscriber' => [
                    'id' => $result['subscriber']->id,
                    'name' => $result['subscriber']->name,
                    'slug' => $result['subscriber']->slug,
                ],
            ],
        );
    }

    public function ownerReset(OwnerResetSubscriberRequest $request, Subscriber $subscriber): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $result = $this->subscriberService->ownerReset(
            $subscriber,
            $request->validated(),
            $admin,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Owner password reset link sent successfully.',
            $result,
        );
    }

    public function storeCredit(StoreSubscriberCreditRequest $request, Subscriber $subscriber): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $credit = $this->subscriberService->addCredit(
            $subscriber,
            $request->validated(),
            $admin,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Credit added successfully.',
            ['credit' => (new PlatformCreditResource($credit))->resolve()],
            status: 201,
        );
    }

    public function usage(Subscriber $subscriber): JsonResponse
    {
        return ApiResponse::success(
            'Subscriber usage retrieved successfully.',
            ['usage' => $this->subscriberService->usage($subscriber)],
        );
    }

    public function auditLogs(Request $request, Subscriber $subscriber): JsonResponse
    {
        $paginator = $this->subscriberService->auditLogs(
            $subscriber,
            (int) $request->integer('per_page', 25),
        );

        return ApiResponse::success(
            'Platform audit logs retrieved successfully.',
            [
                'audit_logs' => PlatformAuditLogResource::collection($paginator->getCollection())->resolve(),
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function destroy(Subscriber $subscriber): JsonResponse
    {
        $this->subscriberService->delete($subscriber);

        return ApiResponse::success('Subscriber deleted successfully.');
    }
}
