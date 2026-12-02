<?php

use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

Route::get('/', SpaController::class);

// Fallback oficial SPA para todas las rutas de Angular (/login, /dashboard, /apiarios, etc.)
Route::fallback(SpaController::class);
