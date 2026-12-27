<?php

use App\Http\Controllers\Api\V1\Webhooks\InsuranceWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    require __DIR__.'/api/v1/admin.php';
    require __DIR__.'/api/v1/subscriber.php';

    Route::post('webhooks/insurance', InsuranceWebhookController::class)
        ->middleware('throttle:60,1')
        ->name('webhooks.insurance');
});
