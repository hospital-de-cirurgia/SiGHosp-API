<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::get('/overview', fn (): JsonResponse => response()->json([
    'data' => [
        'name' => config('modules.patrimonio.name'),
        'description' => config('modules.patrimonio.description'),
    ],
]));
