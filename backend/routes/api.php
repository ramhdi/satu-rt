<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\FamilyCardController;
use App\Http\Controllers\Api\V1\FamilyCardMemberController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\HouseholdUnitController;
use App\Http\Controllers\Api\V1\MutationController;
use App\Http\Controllers\Api\V1\PersonController;
use App\Http\Controllers\Api\V1\PingController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ResidentController;
use App\Http\Controllers\Api\V1\SettingController;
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

            Route::get('settings', [SettingController::class, 'show']);
            Route::patch('settings', [SettingController::class, 'update']);

            Route::apiResource('household-units', HouseholdUnitController::class)->parameters(['household-units' => 'householdUnit']);

            Route::apiResource('persons', PersonController::class);
            Route::post('persons/{person}/merge', [PersonController::class, 'merge']);

            Route::apiResource('family-cards', FamilyCardController::class)->parameters(['family-cards' => 'familyCard']);
            Route::get('family-cards/{familyCard}/members', [FamilyCardController::class, 'members']);
            Route::post('family-cards/{familyCard}/members', [FamilyCardController::class, 'addMember']);
            Route::post('family-cards/{familyCard}/move', [FamilyCardController::class, 'move']);
            Route::patch('family-card-members/{familyCardMember}', [FamilyCardMemberController::class, 'update']);
            Route::post('family-card-members/{familyCardMember}/end', [FamilyCardMemberController::class, 'end']);
            Route::post('family-card-members/{familyCardMember}/move', [FamilyCardMemberController::class, 'move']);

            Route::apiResource('residents', ResidentController::class);

            Route::apiResource('mutations', MutationController::class)->only(['index', 'store', 'show']);
            Route::post('mutations/{mutation}/void', [MutationController::class, 'void']);

            Route::post('documents/review', [DocumentController::class, 'review']);
            Route::post('documents/apply', [DocumentController::class, 'apply']);
            Route::get('document-checklist', [DocumentController::class, 'checklist']);

            Route::get('dashboard', [ReportController::class, 'dashboard']);
            Route::get('reports/{id}', [ReportController::class, 'show'])->where('id', 'r[1-5]');
        });
    });
});
