<?php

namespace App\Http\Controllers\Api\V1\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Settings\StoreAnnouncementRequest;
use App\Http\Resources\Api\V1\Admin\AnnouncementResource;
use App\Models\Admin\Admin;
use App\Services\Admin\AnnouncementService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class AnnouncementController extends Controller
{
    public function __construct(private AnnouncementService $announcementService) {}

    public function index(): JsonResponse
    {
        $announcements = $this->announcementService->list();

        return ApiResponse::success(
            'Announcements retrieved successfully.',
            [
                'announcements' => AnnouncementResource::collection($announcements)->resolve(),
            ],
        );
    }

    public function store(StoreAnnouncementRequest $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $announcement = $this->announcementService->create(
            $request->validated(),
            $admin,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Announcement published successfully.',
            ['announcement' => (new AnnouncementResource($announcement))->resolve()],
            status: 201,
        );
    }
}
