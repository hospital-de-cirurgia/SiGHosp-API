<?php

use App\Http\Controllers\Api\V1\EventController;
use Illuminate\Support\Facades\Route;

Route::prefix('events')->controller(EventController::class)->group(function (): void {
    Route::get('/', 'index');
    Route::get('/meta', 'meta');
    Route::post('/types', 'storeType');
    Route::post('/', 'store');
    Route::put('/{event}', 'update')->whereNumber('event');
    Route::get('/{event}/preview', 'preview')->whereNumber('event');
    Route::get('/{event}/history', 'history')->whereNumber('event');
    Route::get('/{event}/deliveries', 'deliveries')->whereNumber('event');
    Route::post('/{event}/publish', 'publish')->whereNumber('event');
    Route::post('/{event}/archive', 'archive')->whereNumber('event');
    Route::post('/{event}/cancel', 'cancel')->whereNumber('event');
});
