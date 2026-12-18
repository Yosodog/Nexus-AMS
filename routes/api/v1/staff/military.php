<?php

use App\Http\Controllers\API\V1\Staff\Military\BeigeAlertController;
use App\Http\Controllers\API\V1\Staff\Military\RaidController;
use App\Http\Controllers\API\V1\Staff\Military\RebuildingController;
use App\Http\Controllers\API\V1\Staff\Military\SpyCampaignController;
use App\Http\Controllers\API\V1\Staff\Military\WarAidController;
use App\Http\Controllers\API\V1\Staff\Military\WarController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

/*
| Staff military administration: wars, raids, beige alerts, war aid, rebuilding and spy campaigns.
| Military operations (war rooms, plans, counters) live in routes/api/milcom.php.
*/

$read = 'api.scope:staff-military:read';
$write = 'api.scope:staff-military:write';

// Wars
Route::get('/wars', [WarController::class, 'index'])
    ->middleware([$read, 'can:view-wars'])
    ->name('wars.index');

// Raids
Route::get('/raids', [RaidController::class, 'index'])
    ->middleware([$read, 'can:view-raids'])
    ->name('raids.index');
Route::get('/raids/assessment', [RaidController::class, 'assessment'])
    ->middleware([$read, 'can:view-diagnostic-info'])
    ->name('raids.assessment');
Route::post('/raids/no-raid', [RaidController::class, 'storeNoRaid'])
    ->middleware([$write, 'can:manage-raids'])
    ->name('raids.no-raid.store');
Route::delete('/raids/no-raid/{noRaidEntry}', [RaidController::class, 'destroyNoRaid'])
    ->middleware([$write, 'can:manage-raids'])
    ->whereNumber('noRaidEntry')
    ->name('raids.no-raid.destroy');
Route::put('/raids/top-cap', [RaidController::class, 'updateTopCap'])
    ->middleware([$write, 'can:manage-raids'])
    ->name('raids.top-cap.update');

// Beige alerts
Route::get('/beige-alerts', [BeigeAlertController::class, 'index'])
    ->middleware([$read, 'can:view-raids'])
    ->name('beige-alerts.index');
Route::post('/beige-alerts/alliances', [BeigeAlertController::class, 'storeAlliance'])
    ->middleware([$write, 'can:manage-raids'])
    ->name('beige-alerts.alliances.store');
Route::delete('/beige-alerts/alliances/{beigeAlertAlliance}', [BeigeAlertController::class, 'destroyAlliance'])
    ->middleware([$write, 'can:manage-raids'])
    ->whereNumber('beigeAlertAlliance')
    ->name('beige-alerts.alliances.destroy');

// War aid
Route::get('/war-aid', [WarAidController::class, 'index'])
    ->middleware([$read, 'can:view-war-aid'])
    ->name('war-aid.index');
Route::post('/war-aid/{warAidRequest}/approve', [WarAidController::class, 'approve'])
    ->middleware([$write, 'can:manage-war-aid', 'api.dangerous', BlockWhenPWDown::class, 'api.idempotent:required'])
    ->whereNumber('warAidRequest')
    ->name('war-aid.approve');
Route::post('/war-aid/{warAidRequest}/deny', [WarAidController::class, 'deny'])
    ->middleware([$write, 'can:manage-war-aid', BlockWhenPWDown::class])
    ->whereNumber('warAidRequest')
    ->name('war-aid.deny');

// Rebuilding
Route::get('/rebuilding', [RebuildingController::class, 'index'])
    ->middleware([$read, 'can:view-rebuilding'])
    ->name('rebuilding.index');
Route::get('/rebuilding/requests', [RebuildingController::class, 'requests'])
    ->middleware([$read, 'can:view-rebuilding'])
    ->name('rebuilding.requests.index');
Route::post('/rebuilding/requests/{rebuildingRequest}/approve', [RebuildingController::class, 'approve'])
    ->middleware([$write, 'can:manage-rebuilding', 'api.dangerous', BlockWhenPWDown::class, 'api.idempotent:required'])
    ->whereNumber('rebuildingRequest')
    ->name('rebuilding.requests.approve');
Route::post('/rebuilding/requests/{rebuildingRequest}/deny', [RebuildingController::class, 'deny'])
    ->middleware([$write, 'can:manage-rebuilding', BlockWhenPWDown::class])
    ->whereNumber('rebuildingRequest')
    ->name('rebuilding.requests.deny');
Route::post('/rebuilding/tiers', [RebuildingController::class, 'storeTier'])
    ->middleware([$write, 'can:manage-rebuilding'])
    ->name('rebuilding.tiers.store');
Route::put('/rebuilding/tiers/{tier}', [RebuildingController::class, 'updateTier'])
    ->middleware([$write, 'can:manage-rebuilding'])
    ->whereNumber('tier')
    ->name('rebuilding.tiers.update');
Route::delete('/rebuilding/tiers/{tier}', [RebuildingController::class, 'destroyTier'])
    ->middleware([$write, 'can:manage-rebuilding'])
    ->whereNumber('tier')
    ->name('rebuilding.tiers.destroy');
Route::post('/rebuilding/ineligible', [RebuildingController::class, 'markIneligible'])
    ->middleware([$write, 'can:manage-rebuilding'])
    ->name('rebuilding.ineligible.store');
Route::delete('/rebuilding/ineligible/{ineligibility}', [RebuildingController::class, 'clearIneligible'])
    ->middleware([$write, 'can:manage-rebuilding'])
    ->whereNumber('ineligibility')
    ->name('rebuilding.ineligible.destroy');
Route::post('/rebuilding/refresh-estimates', [RebuildingController::class, 'refreshEstimates'])
    ->middleware([$write, 'can:manage-rebuilding'])
    ->name('rebuilding.refresh-estimates');

// Spy campaigns
Route::get('/spy-campaigns', [SpyCampaignController::class, 'index'])
    ->middleware([$read, 'can:view-spies'])
    ->name('spy-campaigns.index');
Route::post('/spy-campaigns', [SpyCampaignController::class, 'store'])
    ->middleware([$write, 'can:manage-spies'])
    ->name('spy-campaigns.store');
Route::get('/spy-campaigns/{spyCampaign}', [SpyCampaignController::class, 'show'])
    ->middleware([$read, 'can:view-spies'])
    ->whereNumber('spyCampaign')
    ->name('spy-campaigns.show');
Route::put('/spy-campaigns/{spyCampaign}', [SpyCampaignController::class, 'update'])
    ->middleware([$write, 'can:manage-spies'])
    ->whereNumber('spyCampaign')
    ->name('spy-campaigns.update');
Route::post('/spy-campaigns/{spyCampaign}/alliances', [SpyCampaignController::class, 'addAlliance'])
    ->middleware([$write, 'can:manage-spies'])
    ->whereNumber('spyCampaign')
    ->name('spy-campaigns.alliances.store');
Route::delete('/spy-campaigns/{spyCampaign}/alliances/{spyCampaignAlliance}', [SpyCampaignController::class, 'removeAlliance'])
    ->middleware([$write, 'can:manage-spies'])
    ->whereNumber(['spyCampaign', 'spyCampaignAlliance'])
    ->name('spy-campaigns.alliances.destroy');
Route::post('/spy-campaigns/{spyCampaign}/rounds', [SpyCampaignController::class, 'addRound'])
    ->middleware([$write, 'can:manage-spies'])
    ->whereNumber('spyCampaign')
    ->name('spy-campaigns.rounds.store');
Route::get('/spy-rounds/{spyRound}', [SpyCampaignController::class, 'round'])
    ->middleware([$read, 'can:view-spies'])
    ->whereNumber('spyRound')
    ->name('spy-rounds.show');
Route::post('/spy-rounds/{spyRound}/generate', [SpyCampaignController::class, 'generate'])
    ->middleware([$write, 'can:manage-spies'])
    ->whereNumber('spyRound')
    ->name('spy-rounds.generate');
