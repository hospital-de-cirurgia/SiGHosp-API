<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\MetaController;
use Modules\Admin\Http\Controllers\RoleController;
use Modules\Admin\Http\Controllers\UserController;

Route::middleware('admin')->group(function (): void {
    Route::get('/meta', MetaController::class);
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user');
    Route::put('/users/{user}', [UserController::class, 'update'])->whereNumber('user');
    Route::put('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->whereNumber('role');
});
