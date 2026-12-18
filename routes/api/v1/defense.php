<?php

use App\Http\Controllers\API\V1\Defense\BlockadeReliefController;
use App\Http\Controllers\API\V1\Defense\CounterFinderController;
use App\Http\Controllers\API\V1\Defense\IntelReportController;
use App\Http\Controllers\API\V1\Defense\LeaderboardController;
use App\Http\Controllers\API\V1\Defense\RaidResultsController;
use App\Http\Controllers\API\V1\Defense\RebuildingController;
use App\Http\Controllers\API\V1\Defense\WarAidController;
use App\Http\Controllers\API\V1\Defense\WarStatsController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

/*
| Member defense tools. The raid finder, simulators and nation profitability
| endpoints predate these and stay in routes/api/member.php.
*/

Route::prefix('defense')->name('defense.')->group(function (): void {
    Route::get('/counters/{nation?}', [CounterFinderController::class, 'index'])
        ->whereNumber('nation')
        ->middleware(['api.scope:defense:read', 'can:view-wars'])
        ->name('counters');

    Route::get('/war-aid', [WarAidController::class, 'index'])
        ->middleware('api.scope:defense:read')
        ->name('war-aid.index');
    Route::post('/war-aid', [WarAidController::class, 'store'])
        ->middleware(['api.scope:defense:write', BlockWhenPWDown::class, 'api.idempotent:required'])
        ->name('war-aid.store');

    Route::get('/rebuilding', [RebuildingController::class, 'index'])
        ->middleware('api.scope:defense:read')
        ->name('rebuilding.index');
    Route::post('/rebuilding', [RebuildingController::class, 'store'])
        ->middleware(['api.scope:defense:write', BlockWhenPWDown::class, 'api.idempotent:required'])
        ->name('rebuilding.store');

    Route::get('/raid-results', [RaidResultsController::class, 'index'])
        ->middleware('api.scope:defense:read')
        ->name('raid-results');

    Route::get('/war-stats', [WarStatsController::class, 'show'])
        ->middleware('api.scope:defense:read')
        ->name('war-stats');

    Route::get('/raid-leaderboard', [LeaderboardController::class, 'raidPerformance'])
        ->middleware(['api.scope:defense:read', 'throttle:raid-leaderboards'])
        ->name('raid-leaderboard');

    Route::get('/intel', [IntelReportController::class, 'index'])
        ->middleware('api.scope:defense:read')
        ->name('intel.index');
    Route::post('/intel', [IntelReportController::class, 'store'])
        ->middleware('api.scope:defense:write')
        ->name('intel.store');

    Route::get('/blockade-relief', [BlockadeReliefController::class, 'index'])
        ->middleware('api.scope:defense:read')
        ->name('blockade-relief.index');
    Route::post('/blockade-relief', [BlockadeReliefController::class, 'store'])
        ->middleware('api.scope:defense:write')
        ->name('blockade-relief.store');
    Route::post('/blockade-relief/{blockadeReliefRequest}/claim', [BlockadeReliefController::class, 'claim'])
        ->middleware('api.scope:defense:write')
        ->name('blockade-relief.claim');
    Route::post('/blockade-relief/{blockadeReliefRequest}/cancel', [BlockadeReliefController::class, 'cancel'])
        ->middleware('api.scope:defense:write')
        ->name('blockade-relief.cancel');
});

Route::get('/leaderboards/{board?}', [LeaderboardController::class, 'show'])
    ->middleware(['api.scope:defense:read', 'throttle:raid-leaderboards'])
    ->name('leaderboards.show');
