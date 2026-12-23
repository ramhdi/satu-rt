<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\PingController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserDirectoryController;
use Illuminate\Support\Facades\Route;

// Mounted under /api by bootstrap/app.php.
Route::prefix('v1')->group(function (): void {
    // Public: used by the mobile app to check the server is reachable (offline detection).
    Route::get('ping', PingController::class);
    Route::get('health', HealthController::class);

    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Everything below needs a valid device token of an active user.
    Route::middleware(['auth:sanctum', 'active', 'slide-token'])->group(function (): void {
        // Allowed even while a temporary password is still in force.
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/change-password', [AuthController::class, 'changePassword']);

        Route::middleware('password-changed')->group(function (): void {
            Route::get('user-directory', UserDirectoryController::class);

            Route::get('devices', [DeviceController::class, 'index']);
            Route::delete('devices/{id}', [DeviceController::class, 'destroy'])->whereNumber('id');

            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::patch('users/{user}', [UserController::class, 'update'])->whereNumber('user');
            Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->whereNumber('user');
            Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->whereNumber('user');
            Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->whereNumber('user');
            Route::post('users/{user}/transfer-head', [UserController::class, 'transferHead'])->whereNumber('user');
        });
    });
});
