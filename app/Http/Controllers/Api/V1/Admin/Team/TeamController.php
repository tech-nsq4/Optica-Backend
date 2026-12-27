<?php

namespace App\Http\Controllers\Api\V1\Admin\Team;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Team\StoreTeamMemberRequest;
use App\Http\Requests\Api\V1\Admin\Team\UpdateTeamMemberPasswordRequest;
use App\Http\Requests\Api\V1\Admin\Team\UpdateTeamMemberRequest;
use App\Http\Resources\Api\V1\Admin\AdminResource;
use App\Models\Admin\Admin;
use App\Services\Admin\TeamService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function __construct(private TeamService $teamService) {}

    public function index(): JsonResponse
    {
        $members = $this->teamService->list();

        return ApiResponse::success(
            'Team members retrieved successfully.',
            [
                'members' => AdminResource::collection($members)->resolve(),
            ],
        );
    }

    public function roles(): JsonResponse
    {
        return ApiResponse::success(
            'Role permission matrix retrieved successfully.',
            $this->teamService->rolesMatrix(),
        );
    }

    public function store(StoreTeamMemberRequest $request): JsonResponse
    {
        /** @var Admin $actor */
        $actor = $request->user();

        $member = $this->teamService->create(
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Team member invited successfully.',
            ['member' => (new AdminResource($member))->resolve()],
            status: 201,
        );
    }

    public function update(UpdateTeamMemberRequest $request, Admin $admin): JsonResponse
    {
        /** @var Admin $actor */
        $actor = $request->user();

        $member = $this->teamService->update(
            $admin,
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Team member updated successfully.',
            ['member' => (new AdminResource($member))->resolve()],
        );
    }

    public function updatePassword(UpdateTeamMemberPasswordRequest $request, Admin $admin): JsonResponse
    {
        /** @var Admin $actor */
        $actor = $request->user();

        $member = $this->teamService->updatePassword(
            $admin,
            $request->validated(),
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Team member password updated successfully.',
            ['member' => (new AdminResource($member))->resolve()],
        );
    }

    public function suspend(Request $request, Admin $admin): JsonResponse
    {
        /** @var Admin $actor */
        $actor = $request->user();

        $member = $this->teamService->suspend(
            $admin,
            $actor,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Team member suspended successfully.',
            ['member' => (new AdminResource($member))->resolve()],
        );
    }
}
