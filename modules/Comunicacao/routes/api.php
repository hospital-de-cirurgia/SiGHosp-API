<?php

use Illuminate\Support\Facades\Route;
use Modules\Comunicacao\Http\Controllers\EventSettingsController;

require __DIR__.'/events.php';

Route::middleware('admin')->prefix('automations')->controller(EventSettingsController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::put('/{code}', 'update');
});
