<?php

use App\Http\Controllers\API\V1\Programs\DirectDepositController;
use App\Http\Controllers\API\V1\Programs\GrowthCircleController;
use App\Http\Controllers\API\V1\Programs\MmrAssistantController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

Route::get('/direct-deposit', [DirectDepositController::class, 'show'])
    ->middleware('api.scope:programs:read')
    ->name('direct-deposit.show');

Route::post('/direct-deposit/enrollment', [DirectDepositController::class, 'store'])
    ->middleware(['api.scope:programs:write', BlockWhenPWDown::class])
    ->name('direct-deposit.enrollment.store');

Route::delete('/direct-deposit/enrollment', [DirectDepositController::class, 'destroy'])
    ->middleware(['api.scope:programs:write', BlockWhenPWDown::class])
    ->name('direct-deposit.enrollment.destroy');

Route::get('/growth-circles', [GrowthCircleController::class, 'show'])
    ->middleware('api.scope:programs:read')
    ->name('growth-circles.show');

Route::post('/growth-circles/enrollment', [GrowthCircleController::class, 'store'])
    ->middleware(['api.scope:programs:write', BlockWhenPWDown::class])
    ->name('growth-circles.enrollment.store');

Route::get('/mmr-assistant', [MmrAssistantController::class, 'show'])
    ->middleware('api.scope:programs:read')
    ->name('mmr-assistant.show');

Route::put('/mmr-assistant', [MmrAssistantController::class, 'update'])
    ->middleware('api.scope:programs:write')
    ->name('mmr-assistant.update');
