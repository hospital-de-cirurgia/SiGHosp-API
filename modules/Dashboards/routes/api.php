<?php

use Illuminate\Support\Facades\Route;
use Modules\Dashboards\Http\Controllers\DashboardController;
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
