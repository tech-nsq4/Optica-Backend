<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Settings\UpdateBrandingSettingsRequest;
use App\Http\Requests\Api\V1\Subscriber\Settings\UpdateMessagesSettingsRequest;
use App\Http\Requests\Api\V1\Subscriber\Settings\UpdateOrganizationSettingsRequest;
use App\Http\Requests\Api\V1\Subscriber\Settings\UpdateSalesSettingsRequest;
use App\Http\Requests\Api\V1\Subscriber\Settings\UploadLogoRequest;
use App\Models\User;
use App\Services\Subscriber\SettingsService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    public function __construct(private SettingsService $settingsService) {}

    public function show(string $tab): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        return ApiResponse::success(
            'Settings retrieved successfully.',
            $this->settingsService->show($user, $tab),
        );
    }

    public function updateOrganization(UpdateOrganizationSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Organization settings saved successfully.',
            $this->settingsService->updateOrganization($user, $request->validated()),
        );
    }

    public function updateBranding(UpdateBrandingSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Branding settings saved successfully.',
            $this->settingsService->updateBranding($user, $request->validated()),
        );
    }

    public function uploadLogo(UploadLogoRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Logo uploaded successfully.',
            $this->settingsService->uploadLogo($user, $request->file('logo')),
        );
    }

    public function updateSales(UpdateSalesSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Sales settings saved successfully.',
            $this->settingsService->updateSales($user, $request->validated()),
        );
    }

    public function updateMessages(UpdateMessagesSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Message templates saved successfully.',
            $this->settingsService->updateMessages($user, $request->validated()),
        );
    }
}
