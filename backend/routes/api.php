<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PingController;
use Illuminate\Support\Facades\Route;

// Mounted under /api by bootstrap/app.php.
Route::prefix('v1')->group(function (): void {
    // Public: used by the mobile app to check the server is reachable (offline detection).
    Route::get('ping', PingController::class);
    Route::get('health', HealthController::class);
});
