<?php

use App\Http\Controllers\Api\V1\ManageReleaseController;
use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\MetaController;
use Modules\Admin\Http\Controllers\RoleController;
use Modules\Admin\Http\Controllers\UserController;

Route::middleware('admin')->group(function (): void {
    require __DIR__.'/../../Comunicacao/routes/events.php';

    Route::prefix('app-releases')->controller(ManageReleaseController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::put('/{release}', 'update')->whereNumber('release');
        Route::post('/{release}/publish', 'publish')->whereNumber('release');
        Route::post('/{release}/withdraw', 'withdraw')->whereNumber('release');
    });
    Route::get('/meta', MetaController::class);
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user');
    Route::put('/users/{user}', [UserController::class, 'update'])->whereNumber('user');
    Route::put('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->whereNumber('role');
});
