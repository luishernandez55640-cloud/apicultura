<?php

use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

Route::get('/', SpaController::class);

// Fallback SPA para rutas de Angular en producción (excluye /api, /up y /storage)
Route::get('/{any}', SpaController::class)
    ->where('any', '^(?!api(?:/|$)|up(?:/|$)|storage(?:/|$)).*');
