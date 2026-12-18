<?php

use App\Http\Controllers\API\AccountController;
use App\Http\Controllers\API\MembersController;
use App\Http\Controllers\API\NationProfitabilityController;
use App\Http\Controllers\API\RaidFinderController;
use App\Http\Controllers\API\TradePriceController;
use App\Http\Controllers\API\WarSimulatorController as ApiWarSimulatorController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\Api\EnsureApiTokenAccessAllowed;
use App\Http\Middleware\Api\ForceJsonResponse;
use App\Http\Middleware\EnsureMfaConfigured;
use App\Support\Api\ApiRouteStack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Endpoints that existed before API v1 was expanded. Their paths and response
| shapes are kept as they were so existing integrations continue to work.
*/

Route::middleware([ForceJsonResponse::class, 'auth:sanctum', EnsureMfaConfigured::class, EnsureApiTokenAccessAllowed::class, 'throttle:api'])->prefix('v1')->group(function () {
    Route::get('/nations/{nationId}/profitability', [NationProfitabilityController::class, 'show'])
        ->middleware(['api.scope:defense:read', 'throttle:profitability-calculations'])
        ->name('api.v1.nations.profitability');
});

Route::prefix('v1')->middleware(ApiRouteStack::member())->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('api.scope:profile:read')->name('api.v1.user');

    Route::get('/accounts', [AccountController::class, 'getUserAccounts'])
        ->middleware('api.scope:accounts:read')
        ->name('api.v1.accounts.index');
    Route::post('/accounts/{account}/deposit-request', [AccountController::class, 'createDepositRequest'])
        ->middleware('api.scope:accounts:write')
        ->name('api.v1.accounts.deposit-requests.store');
    Route::get('/defense/raid-finder/availability', [RaidFinderController::class, 'availability'])
        ->middleware(['api.scope:defense:read', 'throttle:6,1'])->name('api.raid-finder.availability');
    Route::post('/defense/raid-finder/claims', [RaidFinderController::class, 'claim'])
        ->middleware(['api.scope:defense:write', 'throttle:30,1'])->name('api.raid-finder.claims.store');
    Route::delete('/defense/raid-finder/claims/{claim}', [RaidFinderController::class, 'releaseClaim'])
        ->middleware(['api.scope:defense:write', 'throttle:30,1'])->name('api.raid-finder.claims.destroy');
    Route::get('/defense/raid-finder/{nation_id?}', [RaidFinderController::class, 'show'])
        ->middleware(['api.scope:defense:read', 'throttle:raid-finder'])
        ->name('api.raid-finder.show');
    Route::get('/members', [MembersController::class, 'index'])
        ->middleware([AdminMiddleware::class, 'can:view-members', 'api.scope:staff-people:read'])
        ->name('api.v1.staff.members.index');
    Route::get('/trade-prices/average-24h', [TradePriceController::class, 'average24h'])
        ->middleware('api.scope:market:read')
        ->name('api.v1.trade-prices.average-24h');

    Route::prefix('simulators')->middleware('api.scope:defense:read')->group(function () {
        Route::get('/war/defaults', [ApiWarSimulatorController::class, 'defaults'])->name('api.v1.simulators.war-defaults');
        Route::get('/nations/{nationId}', [ApiWarSimulatorController::class, 'nation'])->name('api.v1.simulators.nation');
        Route::get('/wars/{warId}', [ApiWarSimulatorController::class, 'war'])->name('api.v1.simulators.war');
        Route::post('/run', [ApiWarSimulatorController::class, 'run'])
            ->middleware('throttle:war-simulations')
            ->name('api.v1.simulators.run');
    });
});
