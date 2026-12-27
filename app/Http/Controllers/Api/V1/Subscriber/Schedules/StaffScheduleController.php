<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Schedules;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Schedules\IndexStaffScheduleRequest;
use App\Http\Requests\Api\V1\Subscriber\Schedules\StoreStaffScheduleRequest;
use App\Http\Requests\Api\V1\Subscriber\Schedules\UpdateStaffScheduleRequest;
use App\Http\Resources\Api\V1\Subscriber\StaffScheduleResource;
use App\Models\Subscriber\StaffSchedule;
use App\Models\User;
use App\Services\Subscriber\StaffScheduleService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffScheduleController extends Controller
{
    public function __construct(private StaffScheduleService $staffScheduleService) {}

    public function index(IndexStaffScheduleRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $schedules = $this->staffScheduleService->list($user, $request->validated());

        return ApiResponse::success(
            'Staff schedules retrieved successfully.',
            ['schedules' => StaffScheduleResource::collection($schedules)->resolve()],
        );
    }

    public function store(StoreStaffScheduleRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $schedule = $this->staffScheduleService->create($user, $request->validated());

        return ApiResponse::success(
            'Staff schedule created successfully.',
            ['schedule' => (new StaffScheduleResource($schedule))->resolve()],
            status: 201,
        );
    }

    public function update(UpdateStaffScheduleRequest $request, StaffSchedule $schedule): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $schedule = $this->staffScheduleService->update($user, $schedule, $request->validated());

        return ApiResponse::success(
            'Staff schedule updated successfully.',
            ['schedule' => (new StaffScheduleResource($schedule))->resolve()],
        );
    }

    public function destroy(Request $request, StaffSchedule $schedule): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->staffScheduleService->delete($user, $schedule);

        return ApiResponse::success('Staff schedule deleted successfully.');
    }
}
