<?php

use App\Http\Controllers\API\V1\Programs\LotteryController;
use App\Http\Controllers\API\V1\Programs\MarketController;
use Illuminate\Support\Facades\Route;

Route::get('/market', [MarketController::class, 'show'])
    ->middleware('api.scope:market:read')
    ->name('market.show');

Route::post('/market/sales', [MarketController::class, 'sell'])
    ->middleware(['api.scope:market:write', 'api.idempotent:required'])
    ->name('market.sales.store');

Route::get('/lottery', [LotteryController::class, 'show'])
    ->middleware('api.scope:market:read')
    ->name('lottery.show');

Route::get('/lottery/tickets', [LotteryController::class, 'tickets'])
    ->middleware('api.scope:market:read')
    ->name('lottery.tickets.index');

Route::post('/lottery/tickets', [LotteryController::class, 'purchase'])
    ->middleware(['api.scope:market:write', 'throttle:lottery-purchases', 'api.idempotent:required'])
    ->name('lottery.tickets.store');
