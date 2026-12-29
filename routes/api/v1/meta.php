<?php

use App\Http\Controllers\API\V1\MetaController;
use Illuminate\Support\Facades\Route;

Route::get('/token', [MetaController::class, 'token'])->name('meta.token');
Route::get('/openapi.json', [MetaController::class, 'openApi'])->name('meta.openapi');
