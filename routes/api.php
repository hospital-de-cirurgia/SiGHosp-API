<?php

use App\Http\Controllers\Api\V1\AppReleaseController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\V1\Auth\ValidateResetTokenController;
use App\Http\Controllers\Api\V1\InboxController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\ModuleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/app/release', AppReleaseController::class);
    Route::post('/auth/login', LoginController::class)->middleware('throttle:login');
    Route::post('/auth/forgot-password', ForgotPasswordController::class)->middleware('throttle:5,1');
    Route::post('/auth/validate-reset-token', ValidateResetTokenController::class)->middleware('throttle:20,1');
    Route::post('/auth/reset-password', ResetPasswordController::class)->middleware('throttle:5,1');

    Route::middleware(['auth:sanctum'])->group(function () {
        Route::middleware('throttle:module-api')->controller(InboxController::class)->group(function (): void {
            Route::get('/notifications', 'index');
            Route::get('/notifications/unread', 'unread');
            Route::put('/notifications/read-all', 'readAll');
            Route::put('/notifications/{notification}/read', 'read')->whereNumber('notification');
            Route::put('/push-device', 'register');
            Route::delete('/push-device', 'unregister');
        });
        Route::get('/me', MeController::class);
        Route::get('/modules', ModuleController::class);
        Route::post('/logout', LogoutController::class);
    });
});
