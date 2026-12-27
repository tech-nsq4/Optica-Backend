<?php

namespace App\Http\Controllers\Api\V1\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\Settings\UpdateGeneralSettingsRequest;
use App\Http\Requests\Api\V1\Admin\Settings\UpdateProviderSettingsRequest;
use App\Models\Admin\Admin;
use App\Services\Admin\SettingsService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    public function __construct(private SettingsService $settingsService) {}

    public function show(): JsonResponse
    {
        return ApiResponse::success(
            'Settings retrieved successfully.',
            ['settings' => $this->settingsService->show()],
        );
    }

    public function updateGeneral(UpdateGeneralSettingsRequest $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $settings = $this->settingsService->updateGeneral(
            $request->validated(),
            $admin,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'General settings updated successfully.',
            ['settings' => $settings],
        );
    }

    public function updateProviders(UpdateProviderSettingsRequest $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        $settings = $this->settingsService->updateProviders(
            $request->validated(),
            $admin,
            $request->ip(),
            $request->userAgent(),
        );

        return ApiResponse::success(
            'Provider settings updated successfully.',
            ['settings' => $settings],
        );
    }
}
