<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Team;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Team\IndexTeamRequest;
use App\Http\Requests\Api\V1\Subscriber\Team\ResetTeamPasswordRequest;
use App\Http\Requests\Api\V1\Subscriber\Team\StoreTeamMemberRequest;
use App\Http\Requests\Api\V1\Subscriber\Team\UpdateTeamMemberRequest;
use App\Http\Resources\Api\V1\Subscriber\TeamMemberResource;
use App\Models\User;
use App\Services\Subscriber\TeamService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class TeamController extends Controller
{
    public function __construct(private TeamService $teamService) {}

    public function index(IndexTeamRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->teamService->list($user, $request->validated());
        $paginator = $result['paginator'];

        return ApiResponse::success(
            'Team members retrieved successfully.',
            [
                'members' => TeamMemberResource::collection($paginator->getCollection())->resolve(),
                'usage' => $result['usage'],
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function store(StoreTeamMemberRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $member = $this->teamService->create($user, $request->validated());

        return ApiResponse::success(
            'Team member created successfully.',
            ['member' => (new TeamMemberResource($member))->resolve()],
            status: 201,
        );
    }

    public function show(User $member): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $member = $this->teamService->findForSubscriber($user, $member);

        return ApiResponse::success(
            'Team member retrieved successfully.',
            ['member' => (new TeamMemberResource($member))->resolve()],
        );
    }

    public function update(UpdateTeamMemberRequest $request, User $member): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $member = $this->teamService->update($user, $member, $request->validated());

        return ApiResponse::success(
            'Team member updated successfully.',
            ['member' => (new TeamMemberResource($member))->resolve()],
        );
    }

    public function resetPassword(ResetTeamPasswordRequest $request, User $member): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $member = $this->teamService->resetPassword($user, $member, $request->validated());

        return ApiResponse::success(
            'Password reset successfully.',
            ['member' => (new TeamMemberResource($member))->resolve()],
        );
    }

    public function logoutAll(User $member): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $member = $this->teamService->logoutAll($user, $member);

        return ApiResponse::success(
            'All sessions ended successfully.',
            ['member' => (new TeamMemberResource($member))->resolve()],
        );
    }

    public function suspend(User $member): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $member = $this->teamService->suspend($user, $member);

        return ApiResponse::success(
            'Team member suspended successfully.',
            ['member' => (new TeamMemberResource($member))->resolve()],
        );
    }

    public function activate(User $member): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $member = $this->teamService->activate($user, $member);

        return ApiResponse::success(
            'Team member activated successfully.',
            ['member' => (new TeamMemberResource($member))->resolve()],
        );
    }
}
