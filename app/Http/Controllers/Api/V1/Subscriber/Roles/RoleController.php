<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Roles;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Roles\StoreRoleRequest;
use App\Http\Requests\Api\V1\Subscriber\Roles\UpdateRoleRequest;
use App\Http\Resources\Api\V1\Subscriber\RoleResource;
use App\Models\Subscriber\Role;
use App\Models\User;
use App\Services\Subscriber\RoleService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    public function __construct(private RoleService $roleService) {}

    public function index(): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $result = $this->roleService->list($user);

        return ApiResponse::success(
            'Roles retrieved successfully.',
            [
                'roles' => RoleResource::collection($result['roles'])->resolve(),
                'catalogue' => $result['catalogue'],
            ],
        );
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $role = $this->roleService->create($user, $request->validated());

        return ApiResponse::success(
            'Role created successfully.',
            ['role' => (new RoleResource($role))->resolve()],
            status: 201,
        );
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $role = $this->roleService->update($user, $role, $request->validated());

        return ApiResponse::success(
            'Role updated successfully.',
            ['role' => (new RoleResource($role))->resolve()],
        );
    }

    public function destroy(Role $role): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $this->roleService->delete($user, $role);

        return ApiResponse::success('Role deleted successfully.');
    }
}
