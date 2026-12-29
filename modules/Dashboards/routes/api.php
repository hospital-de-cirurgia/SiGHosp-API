<?php

use Illuminate\Support\Facades\Route;
use Modules\Dashboards\Http\Controllers\DashboardController;
use Modules\Dashboards\Http\Controllers\DashboardPeriodController;
use Modules\Dashboards\Http\Controllers\OverviewController;

Route::get('/overview', OverviewController::class);

Route::get('/', [DashboardController::class, 'index']);
Route::get('/{dashboard}', [DashboardController::class, 'show'])->whereNumber('dashboard');
Route::get('/{dashboard}/tabs/{key}', [DashboardController::class, 'tab'])->middleware('throttle:dashboard-tabs')
    ->whereNumber('dashboard')
    ->where('key', '[a-z0-9_-]+');
Route::get('/{dashboard}/tabs/{key}/pdf', [DashboardController::class, 'pdf'])->middleware(['throttle:dashboard-pdf', 'throttle:dashboard-tabs'])
    ->whereNumber('dashboard')
    ->where('key', '[a-z0-9_-]+');
Route::get('/{dashboard}/tabs/{key}/excel', [DashboardController::class, 'excel'])->middleware(['throttle:dashboard-pdf', 'throttle:dashboard-tabs'])
    ->whereNumber('dashboard')
    ->where('key', '[a-z0-9_-]+');

Route::prefix('{dashboard}')->whereNumber('dashboard')->controller(DashboardPeriodController::class)->group(function (): void {
    Route::get('/notification-audience', 'audience');
    Route::put('/notification-audience', 'updateAudience');
    Route::get('/periods/{month}', 'show');
    Route::post('/periods/{month}/{transition}', 'transition')->whereIn('transition', ['review', 'publish', 'reopen']);
});
