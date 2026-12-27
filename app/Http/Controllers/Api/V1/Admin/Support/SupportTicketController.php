<?php

namespace App\Http\Controllers\Api\V1\Admin\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Support\AssignSupportTicketRequest;
use App\Http\Requests\Api\V1\Admin\Support\CloseSupportTicketRequest;
use App\Http\Requests\Api\V1\Admin\Support\IndexSupportTicketRequest;
use App\Http\Requests\Api\V1\Admin\Support\ReplySupportTicketRequest;
use App\Http\Resources\Api\V1\Admin\SupportTicketResource;
use App\Models\Admin\Admin;
use App\Models\Admin\SupportTicket;
use App\Services\Admin\SupportTicketService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class SupportTicketController extends Controller
{
    public function __construct(private SupportTicketService $supportTicketService) {}

    public function index(IndexSupportTicketRequest $request): JsonResponse
    {
        $result = $this->supportTicketService->list($request->validated());
        $paginator = $result['paginator'];

        return ApiResponse::success(
            'Support tickets retrieved successfully.',
            [
                'tickets' => SupportTicketResource::collection($paginator->getCollection())->resolve(),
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

    public function show(SupportTicket $ticket): JsonResponse
    {
        $ticket = $this->supportTicketService->find($ticket);

        return ApiResponse::success(
            'Support ticket retrieved successfully.',
            ['ticket' => (new SupportTicketResource($ticket))->resolve()],
        );
    }

    public function reply(ReplySupportTicketRequest $request, SupportTicket $ticket): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $ticket = $this->supportTicketService->reply(
            $admin,
            $ticket,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Reply sent successfully.',
            ['ticket' => (new SupportTicketResource($ticket))->resolve()],
        );
    }

    public function assign(AssignSupportTicketRequest $request, SupportTicket $ticket): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $ticket = $this->supportTicketService->assign(
            $admin,
            $ticket,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Ticket assignment updated successfully.',
            ['ticket' => (new SupportTicketResource($ticket))->resolve()],
        );
    }

    public function close(CloseSupportTicketRequest $request, SupportTicket $ticket): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $ticket = $this->supportTicketService->close(
            $admin,
            $ticket,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Ticket closed successfully.',
            ['ticket' => (new SupportTicketResource($ticket))->resolve()],
        );
    }
}
