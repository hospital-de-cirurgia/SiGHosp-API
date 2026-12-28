<?php

use App\Http\Controllers\Api\V1\EventController;
use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\MetaController;
use Modules\Admin\Http\Controllers\RoleController;
use Modules\Admin\Http\Controllers\UserController;

Route::middleware('admin')->group(function (): void {
    Route::prefix('events')->controller(EventController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::get('/meta', 'meta');
        Route::post('/types', 'storeType');
        Route::post('/', 'store');
        Route::put('/{event}', 'update')->whereNumber('event');
        Route::get('/{event}/preview', 'preview')->whereNumber('event');
        Route::get('/{event}/history', 'history')->whereNumber('event');
        Route::post('/{event}/publish', 'publish')->whereNumber('event');
        Route::post('/{event}/archive', 'archive')->whereNumber('event');
        Route::post('/{event}/cancel', 'cancel')->whereNumber('event');
    });
    Route::get('/meta', MetaController::class);
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user');
    Route::put('/users/{user}', [UserController::class, 'update'])->whereNumber('user');
    Route::put('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->whereNumber('role');
});
