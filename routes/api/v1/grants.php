<?php

use App\Http\Controllers\API\V1\Programs\CityGrantController;
use App\Http\Controllers\API\V1\Programs\GrantController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

Route::get('/grants', [GrantController::class, 'index'])
    ->middleware('api.scope:grants:read')
    ->name('grants.index');

Route::get('/grants/applications', [GrantController::class, 'applications'])
    ->middleware('api.scope:grants:read')
    ->name('grants.applications.index');

Route::get('/grants/{grant:slug}', [GrantController::class, 'show'])
    ->middleware('api.scope:grants:read')
    ->name('grants.show');

Route::post('/grants/{grant:slug}/applications', [GrantController::class, 'apply'])
    ->middleware(['api.scope:grants:write', BlockWhenPWDown::class, 'throttle:grant-requests', 'api.idempotent:required'])
    ->name('grants.applications.store');

Route::get('/city-grants', [CityGrantController::class, 'index'])
    ->middleware('api.scope:grants:read')
    ->name('city-grants.index');

Route::post('/city-grants/requests', [CityGrantController::class, 'store'])
    ->middleware(['api.scope:grants:write', BlockWhenPWDown::class, 'throttle:grant-requests', 'api.idempotent:required'])
    ->name('city-grants.requests.store');
