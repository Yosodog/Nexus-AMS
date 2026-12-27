<?php

use App\Http\Controllers\Admin\BeigeAlertController;
use App\Http\Controllers\Admin\LegacyMilcomRedirectController;
use App\Http\Controllers\Admin\MilcomCounterReimbursementController;
use App\Http\Controllers\Admin\MilcomPageController;
use App\Http\Controllers\Admin\RaidController;
use App\Http\Controllers\Admin\RebuildingController as AdminRebuildingControllerAlias;
use App\Http\Controllers\Admin\SpyCampaignController;
use App\Http\Controllers\Admin\WarAidController as AdminWarAidControllerAlias;
use App\Http\Controllers\Admin\WarController as AdminWarController;
use App\Http\Controllers\RaidResultsController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

// War
Route::get('/defense/wars', [AdminWarController::class, 'index'])->name('admin.wars');

// War Room & Campaign management
Route::prefix('milcom')->middleware('can:manage-war-room')->group(function () {
    Route::get('/', [MilcomPageController::class, 'dashboard'])->name('admin.milcom.dashboard');
    Route::get('/plans', [MilcomPageController::class, 'plans'])->name('admin.milcom.plans');
    Route::get('/plans/create', [MilcomPageController::class, 'createPlan'])
        ->name('admin.milcom.plans.create');
    Route::get('/plans/{operation}/export.csv', [MilcomPageController::class, 'exportPlanCsv'])
        ->name('admin.milcom.plans.export');
    Route::get('/plans/{operation}', [MilcomPageController::class, 'showPlan'])
        ->name('admin.milcom.plans.show');
    Route::get('/counters', [MilcomPageController::class, 'counters'])
        ->name('admin.milcom.counters');
    Route::get('/counters/{operation}/reimbursements', [MilcomCounterReimbursementController::class, 'show'])
        ->name('admin.milcom.counters.reimbursements.show');
    Route::post('/counters/{operation}/reimbursements', [MilcomCounterReimbursementController::class, 'store'])
        ->name('admin.milcom.counters.reimbursements.store');
    Route::get('/archive', [MilcomPageController::class, 'archive'])
        ->name('admin.milcom.archive');
    Route::get('/archive/legacy/{type}/{id}', [MilcomPageController::class, 'legacyHistory'])
        ->name('admin.milcom.archive.legacy');
    Route::get('/archive/{operation}', [MilcomPageController::class, 'operationHistory'])
        ->name('admin.milcom.archive.show');
    Route::get('/settings', [MilcomPageController::class, 'settings'])
        ->name('admin.milcom.settings');
});

// Old Milcom v1 links go to the archive.
Route::get('/war-room', LegacyMilcomRedirectController::class);
Route::get('/war-plans/{plan}/{path?}', LegacyMilcomRedirectController::class)->where('path', '.*');
Route::get('/war-counters/{counter}', LegacyMilcomRedirectController::class);

// Spy Campaigns
Route::get('/spy-campaigns', [SpyCampaignController::class, 'index'])->name('admin.spy-campaigns.index');
Route::post('/spy-campaigns', [SpyCampaignController::class, 'store'])->name('admin.spy-campaigns.store');
Route::get('/spy-campaigns/{spyCampaign}', [SpyCampaignController::class, 'show'])->name('admin.spy-campaigns.show');
Route::put('/spy-campaigns/{spyCampaign}', [SpyCampaignController::class, 'update'])->name('admin.spy-campaigns.update');
Route::post('/spy-campaigns/{spyCampaign}/alliances', [SpyCampaignController::class, 'addAlliance'])->name('admin.spy-campaigns.alliances.store');
Route::delete('/spy-campaigns/{spyCampaign}/alliances/{spyCampaignAlliance}', [SpyCampaignController::class, 'removeAlliance'])->name('admin.spy-campaigns.alliances.destroy');
Route::post('/spy-campaigns/{spyCampaign}/rounds', [SpyCampaignController::class, 'addRound'])->name('admin.spy-campaigns.rounds.store');
Route::post('/spy-campaign-rounds/{spyRound}/generate', [SpyCampaignController::class, 'generate'])->name('admin.spy-campaigns.rounds.generate');
Route::post('/spy-campaign-rounds/{spyRound}/message', [SpyCampaignController::class, 'sendMessages'])->name('admin.spy-campaigns.rounds.message');
Route::get('/spy-campaign-rounds/{spyRound}', [SpyCampaignController::class, 'round'])->name('admin.spy-campaigns.rounds.show');

// War Aid
Route::get('/defense/waraid', [AdminWarAidControllerAlias::class, 'index'])->name(
    'admin.war-aid'
);
Route::patch(
    '/defense/waraid/{WarAidRequest}/approve',
    [AdminWarAidControllerAlias::class, 'approve']
)->name('admin.war-aid.approve')->middleware(BlockWhenPWDown::class);
Route::patch(
    '/defense/waraid/{WarAidRequest}/deny',
    [AdminWarAidControllerAlias::class, 'deny']
)->name('admin.war-aid.deny')->middleware(BlockWhenPWDown::class);
Route::post('/defense/waraid/toggle', [AdminWarAidControllerAlias::class, 'toggle'])->name(
    'admin.war-aid.toggle'
);
Route::get('/defense/rebuilding', [AdminRebuildingControllerAlias::class, 'index'])->name('admin.rebuilding.index');
Route::post('/defense/rebuilding/toggle', [AdminRebuildingControllerAlias::class, 'toggle'])->name(
    'admin.rebuilding.toggle'
);
Route::post('/defense/rebuilding/tiers', [AdminRebuildingControllerAlias::class, 'storeTier'])->name(
    'admin.rebuilding.tiers.store'
);
Route::put('/defense/rebuilding/tiers/{tier}', [AdminRebuildingControllerAlias::class, 'updateTier'])->name(
    'admin.rebuilding.tiers.update'
);
Route::delete('/defense/rebuilding/tiers/{tier}', [AdminRebuildingControllerAlias::class, 'destroyTier'])->name(
    'admin.rebuilding.tiers.destroy'
);
Route::patch(
    '/defense/rebuilding/{RebuildingRequest}/approve',
    [AdminRebuildingControllerAlias::class, 'approve']
)->name('admin.rebuilding.approve')->middleware(BlockWhenPWDown::class);
Route::patch(
    '/defense/rebuilding/{RebuildingRequest}/deny',
    [AdminRebuildingControllerAlias::class, 'deny']
)->name('admin.rebuilding.deny')->middleware(BlockWhenPWDown::class);
Route::post('/defense/rebuilding/ineligible', [AdminRebuildingControllerAlias::class, 'markIneligible'])->name(
    'admin.rebuilding.ineligible.store'
);
Route::delete(
    '/defense/rebuilding/ineligible/{ineligibilityId}',
    [AdminRebuildingControllerAlias::class, 'clearIneligible']
)->name('admin.rebuilding.ineligible.destroy');
Route::post('/defense/rebuilding/refresh-estimates', [AdminRebuildingControllerAlias::class, 'refreshEstimates'])->name(
    'admin.rebuilding.refresh-estimates'
);
Route::post('/defense/rebuilding/reset', [AdminRebuildingControllerAlias::class, 'resetCycle'])->name(
    'admin.rebuilding.reset'
);

Route::get('/defense/raids', [RaidController::class, 'index'])->name('admin.raids.index');
Route::post('/defense/raids/no-raid', [RaidController::class, 'storeNoRaid'])->name(
    'admin.raids.no-raid.store'
);
Route::delete('/defense/raids/no-raid/{id}', [RaidController::class, 'destroyNoRaid'])->name(
    'admin.raids.no-raid.destroy'
);
Route::post('/defense/raids/top-cap', [RaidController::class, 'updateTopCap'])->name(
    'admin.raids.top-cap.update'
);
Route::get('/defense/beige-alerts', [BeigeAlertController::class, 'index'])->name('admin.beige-alerts.index');
Route::post('/defense/beige-alerts/settings', [BeigeAlertController::class, 'updateSettings'])->name(
    'admin.beige-alerts.settings'
);
Route::post('/defense/beige-alerts/alliances', [BeigeAlertController::class, 'storeAlliance'])->name(
    'admin.beige-alerts.alliances.store'
);
Route::delete(
    '/defense/beige-alerts/alliances/{beigeAlertAlliance}',
    [BeigeAlertController::class, 'destroyAlliance']
)->name('admin.beige-alerts.alliances.destroy');

Route::get('/defense/raid-assessment', [RaidResultsController::class, 'admin'])
    ->middleware('can:view-diagnostic-info')->name('admin.raid-assessment');
