<?php

use App\Http\Controllers\Api\V1\Admin\Auth\AuthController;
use App\Http\Controllers\Api\V1\Admin\Billing\BillingController;
use App\Http\Controllers\Api\V1\Admin\Billing\CouponController;
use App\Http\Controllers\Api\V1\Admin\Dashboard\DashboardController;
use App\Http\Controllers\Api\V1\Admin\Health\HealthController;
use App\Http\Controllers\Api\V1\Admin\Locations\AreaController;
use App\Http\Controllers\Api\V1\Admin\Locations\CityController;
use App\Http\Controllers\Api\V1\Admin\Plans\PlanController;
use App\Http\Controllers\Api\V1\Admin\Settings\AnnouncementController;
use App\Http\Controllers\Api\V1\Admin\Settings\InsurerController;
use App\Http\Controllers\Api\V1\Admin\Settings\SettingController;
use App\Http\Controllers\Api\V1\Admin\Subscribers\SubscriberController;
use App\Http\Controllers\Api\V1\Admin\Support\SupportTicketController;
use App\Http\Controllers\Api\V1\Admin\Team\TeamController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('api.admin.')
    ->group(function (): void {
        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::post('login', [AuthController::class, 'login'])
                ->middleware('throttle:admin-login')
                ->name('login');

            Route::post('two-factor', [AuthController::class, 'twoFactor'])
                ->middleware('throttle:admin-two-factor')
                ->name('two-factor');

            Route::middleware(['auth:sanctum', 'admin'])->group(function (): void {
                Route::post('logout', [AuthController::class, 'logout'])->name('logout');
                Route::get('me', [AuthController::class, 'me'])->name('me');
            });
        });

        Route::middleware(['auth:sanctum', 'admin'])->group(function (): void {
            Route::get('dashboard', [DashboardController::class, 'show'])
                ->middleware('admin.permission:dashboard.view')
                ->name('dashboard');

            Route::middleware('admin.permission:health.view')->group(function (): void {
                Route::get('health', [HealthController::class, 'show'])->name('health.show');
                Route::post('health/{check}/run', [HealthController::class, 'run'])->name('health.run');
            });

            Route::middleware('admin.permission:subscribers.view')->group(function (): void {
                Route::get('subscribers', [SubscriberController::class, 'index'])->name('subscribers.index');
                Route::post('subscribers/export', [SubscriberController::class, 'export'])->name('subscribers.export');
                Route::get('subscribers/{subscriber}', [SubscriberController::class, 'show'])->name('subscribers.show');
                Route::get('subscribers/{subscriber}/usage', [SubscriberController::class, 'usage'])->name('subscribers.usage');
                Route::get('subscribers/{subscriber}/audit-logs', [SubscriberController::class, 'auditLogs'])->name('subscribers.audit-logs');
            });

            Route::middleware('admin.permission:subscribers.manage')->group(function (): void {
                Route::post('subscribers', [SubscriberController::class, 'store'])->name('subscribers.store');
                Route::put('subscribers/{subscriber}', [SubscriberController::class, 'update'])->name('subscribers.update');
                Route::patch('subscribers/{subscriber}', [SubscriberController::class, 'update']);
                Route::delete('subscribers/{subscriber}', [SubscriberController::class, 'destroy'])->name('subscribers.destroy');
                Route::post('subscribers/{subscriber}/plan', [SubscriberController::class, 'changePlan'])->name('subscribers.plan');
                Route::post('subscribers/{subscriber}/owner-reset', [SubscriberController::class, 'ownerReset'])->name('subscribers.owner-reset');
                Route::post('subscribers/{subscriber}/credits', [SubscriberController::class, 'storeCredit'])->name('subscribers.credits');
            });

            Route::post('subscribers/{subscriber}/status', [SubscriberController::class, 'changeStatus'])
                ->middleware('admin.permission:subscribers.manage_status')
                ->name('subscribers.status');

            Route::post('subscribers/{subscriber}/impersonate', [SubscriberController::class, 'impersonate'])
                ->middleware('admin.permission:subscribers.impersonate_read')
                ->name('subscribers.impersonate');

            Route::middleware('admin.permission:plans.manage')->group(function (): void {
                Route::apiResource('plans', PlanController::class)
                    ->only(['index', 'store', 'show', 'update']);
            });

            Route::middleware('admin.permission:settings.manage')->group(function (): void {
                Route::apiResource('cities', CityController::class);
                Route::apiResource('areas', AreaController::class);

                Route::get('settings', [SettingController::class, 'show'])->name('settings.show');
                Route::put('settings/general', [SettingController::class, 'updateGeneral'])->name('settings.general');
                Route::put('settings/providers', [SettingController::class, 'updateProviders'])->name('settings.providers');

                Route::apiResource('insurers', InsurerController::class);

                Route::apiResource('announcements', AnnouncementController::class)
                    ->only(['index', 'store']);
            });

            Route::prefix('support')->name('support.')->group(function (): void {
                Route::get('tickets', [SupportTicketController::class, 'index'])
                    ->middleware('admin.permission:support.view')
                    ->name('tickets.index');
                Route::get('tickets/{ticket}', [SupportTicketController::class, 'show'])
                    ->middleware('admin.permission:support.view')
                    ->name('tickets.show');
                Route::post('tickets/{ticket}/replies', [SupportTicketController::class, 'reply'])
                    ->middleware('admin.permission:support.manage')
                    ->name('tickets.replies');
                Route::post('tickets/{ticket}/assign', [SupportTicketController::class, 'assign'])
                    ->middleware('admin.permission:support.manage')
                    ->name('tickets.assign');
                Route::post('tickets/{ticket}/close', [SupportTicketController::class, 'close'])
                    ->middleware('admin.permission:support.manage')
                    ->name('tickets.close');
            });

            Route::middleware('admin.permission:billing.manage')->prefix('billing')->name('billing.')->group(function (): void {
                Route::get('/', [BillingController::class, 'summary'])->name('summary');
                Route::get('invoices', [BillingController::class, 'invoices'])->name('invoices');
                Route::get('failed-payments', [BillingController::class, 'failedPayments'])->name('failed-payments');
                Route::post('invoices/{invoice}/retry', [BillingController::class, 'retry'])->name('invoices.retry');
                Route::post('invoices/{invoice}/payment-link', [BillingController::class, 'paymentLink'])->name('invoices.payment-link');
            });

            Route::apiResource('coupons', CouponController::class)
                ->only(['index', 'store'])
                ->middleware('admin.permission:billing.manage');

            Route::middleware('admin.permission:team.manage')->prefix('team')->name('team.')->group(function (): void {
                Route::get('/', [TeamController::class, 'index'])->name('index');
                Route::post('/', [TeamController::class, 'store'])->name('store');
                Route::get('roles', [TeamController::class, 'roles'])->name('roles');
                Route::put('{admin}', [TeamController::class, 'update'])->name('update');
                Route::put('{admin}/password', [TeamController::class, 'updatePassword'])->name('password');
                Route::post('{admin}/suspend', [TeamController::class, 'suspend'])->name('suspend');
            });
        });
    });
