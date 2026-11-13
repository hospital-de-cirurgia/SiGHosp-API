<?php

use Illuminate\Support\Facades\Route;
use Modules\Formularios\Http\Controllers\EvaluationController;
use Modules\Formularios\Http\Controllers\FormController;
use Modules\Formularios\Http\Controllers\FormUserController;
use Modules\Formularios\Http\Controllers\OverviewController;
use Modules\Formularios\Http\Controllers\SectorController;

Route::get('/overview', OverviewController::class);

Route::get('/sectors', [SectorController::class, 'index']);
Route::post('/sectors', [SectorController::class, 'store']);

Route::get('/forms/summary', [FormController::class, 'summary']);
Route::get('/forms', [FormController::class, 'index']);
Route::post('/forms', [FormController::class, 'store']);
Route::get('/forms/{form}', [FormController::class, 'show']);
Route::put('/forms/{form}', [FormController::class, 'update']);
Route::delete('/forms/{form}', [FormController::class, 'destroy']);
Route::get('/forms/{form}/users', [FormUserController::class, 'index']);
Route::put('/forms/{form}/users', [FormUserController::class, 'sync']);

Route::get('/evaluations/summary', [EvaluationController::class, 'summary']);
Route::get('/evaluations', [EvaluationController::class, 'index']);
Route::post('/evaluations', [EvaluationController::class, 'store']);
Route::get('/evaluations/{evaluation}', [EvaluationController::class, 'show']);
Route::put('/evaluations/{evaluation}', [EvaluationController::class, 'update']);
Route::post('/evaluations/{evaluation}/star', [EvaluationController::class, 'toggleStar']);
Route::post('/evaluations/{evaluation}/confirm', [EvaluationController::class, 'toggleConfirm']);
Route::delete('/evaluations/{evaluation}', [EvaluationController::class, 'destroy']);
