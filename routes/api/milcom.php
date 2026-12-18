<?php

use App\Http\Controllers\Admin\WarPlanController;
use App\Http\Controllers\API\Milcom\EventController as MilcomEventController;
use App\Http\Controllers\API\Milcom\ObjectiveController as MilcomObjectiveController;
use App\Http\Controllers\API\Milcom\OperationController as MilcomOperationController;
use App\Http\Controllers\API\Milcom\ReadController as MilcomReadController;
use App\Http\Controllers\API\Milcom\SettingsController as MilcomSettingsController;
use App\Http\Middleware\RejectFederationHeldOperation;
use App\Http\Middleware\RequireMilcomV2;
use App\Support\Api\ApiRouteStack;
use Illuminate\Support\Facades\Route;

Route::middleware([...ApiRouteStack::staff(), 'api.scope:staff-military:rw'])
    ->prefix('v1/war-plans')
    ->group(function () {
        Route::get('/{plan}/targets', [WarPlanController::class, 'targetsData'])->name('api.admin.war-plans.targets');
        Route::get('/{plan}/targets/{target}/candidates', [WarPlanController::class, 'targetCandidatesData'])->name('api.admin.war-plans.target-candidates');
        Route::get('/{plan}/assignments', [WarPlanController::class, 'assignmentsData'])->name('api.admin.war-plans.assignments');
        Route::get('/{plan}/friendlies', [WarPlanController::class, 'friendliesData'])->name('api.admin.war-plans.friendlies');
    });

Route::middleware([
    ...ApiRouteStack::staff(),
    'can:manage-war-room',
    'api.scope:staff-military:rw',
    RequireMilcomV2::class,
    RejectFederationHeldOperation::class,
])->prefix('v1/milcom')->group(function () {
    Route::get('/dashboard', [MilcomReadController::class, 'dashboard'])
        ->name('api.milcom.dashboard');
    Route::get('/alliances', [MilcomReadController::class, 'alliances'])
        ->name('api.milcom.alliances.index');
    Route::get('/operations', [MilcomReadController::class, 'operations'])
        ->name('api.milcom.operations.index');
    Route::get('/operations/{operation}', [MilcomReadController::class, 'operation'])
        ->name('api.milcom.operations.show');
    Route::get('/operations/{operation}/objectives', [MilcomReadController::class, 'objectives'])
        ->name('api.milcom.operations.objectives.index');
    Route::get('/operations/{operation}/assignments', [MilcomReadController::class, 'assignments'])
        ->name('api.milcom.operations.assignments.index');
    Route::get('/objectives/{objective}', [MilcomReadController::class, 'objective'])
        ->name('api.milcom.objectives.show');
    Route::get('/incidents', [MilcomReadController::class, 'incidents'])
        ->name('api.milcom.incidents.index');
    Route::get('/incidents/{incident}', [MilcomReadController::class, 'incident'])
        ->name('api.milcom.incidents.show');
    Route::get('/recommendation-runs/{run}', [MilcomReadController::class, 'recommendationRun'])
        ->name('api.milcom.recommendation-runs.show');
    Route::get('/events', [MilcomReadController::class, 'events'])
        ->name('api.milcom.events.index');
    Route::post('/events/{event}/dismiss', [MilcomEventController::class, 'dismiss'])
        ->name('api.milcom.events.dismiss');
    Route::get('/archive/legacy/{type}/{id}', [MilcomReadController::class, 'legacy'])
        ->name('api.milcom.archive.legacy.show');

    Route::post('/operations', [MilcomOperationController::class, 'store'])
        ->name('api.milcom.operations.store');
    Route::put('/operations/{operation}/scope', [MilcomOperationController::class, 'commitScope'])
        ->name('api.milcom.operations.scope.update');
    Route::post('/operations/{operation}/recommendations', [MilcomOperationController::class, 'recommend'])
        ->name('api.milcom.operations.recommendations.store');
    Route::post('/operations/{operation}/objectives/approve', [MilcomOperationController::class, 'batchApprove'])
        ->name('api.milcom.operations.objectives.approve');
    Route::post('/operations/{operation}/objectives/approve-eligible', [MilcomOperationController::class, 'approveEligible'])
        ->name('api.milcom.operations.objectives.approve-eligible');
    Route::post('/operations/{operation}/objectives/approve-reviewable', [MilcomOperationController::class, 'approveReviewable'])
        ->name('api.milcom.operations.objectives.approve-reviewable');
    Route::post('/operations/{operation}/dispatch', [MilcomOperationController::class, 'batchDispatch'])
        ->name('api.milcom.operations.dispatch');
    Route::post('/operations/{operation}/dispatch-ready', [MilcomOperationController::class, 'dispatchReady'])
        ->name('api.milcom.operations.dispatch-ready');
    Route::post('/operations/{operation}/deliver-in-game', [MilcomOperationController::class, 'deliverAssignments'])
        ->name('api.milcom.operations.deliver-in-game');
    Route::post('/operations/{operation}/activate', [MilcomOperationController::class, 'activate'])
        ->name('api.milcom.operations.activate');
    Route::post('/operations/{operation}/complete', [MilcomOperationController::class, 'complete'])
        ->name('api.milcom.operations.complete');
    Route::post('/operations/{operation}/archive', [MilcomOperationController::class, 'archive'])
        ->name('api.milcom.operations.archive');
    Route::post('/operations/{operation}/clone', [MilcomOperationController::class, 'clone'])
        ->name('api.milcom.operations.clone');

    Route::patch('/objectives/{objective}', [MilcomObjectiveController::class, 'update'])
        ->name('api.milcom.objectives.update');
    Route::post('/objectives/{objective}/approve', [MilcomObjectiveController::class, 'approve'])
        ->name('api.milcom.objectives.approve');
    Route::post('/objectives/{objective}/dispatch', [MilcomObjectiveController::class, 'dispatchObjective'])
        ->name('api.milcom.objectives.dispatch');
    Route::put('/objectives/{objective}/assignments', [MilcomObjectiveController::class, 'applyAlternative'])
        ->name('api.milcom.objectives.assignments.update');
    Route::post('/objectives/{objective}/assignments/manual', [MilcomObjectiveController::class, 'setManualAssignment'])
        ->name('api.milcom.objectives.assignments.manual');
    Route::delete(
        '/objectives/{objective}/assignments/{assignment}',
        [MilcomObjectiveController::class, 'releaseAssignment']
    )->name('api.milcom.objectives.assignments.destroy');
    Route::post('/objectives/{objective}/cancel', [MilcomObjectiveController::class, 'cancel'])
        ->name('api.milcom.objectives.cancel');
    Route::post('/objectives/{objective}/dispatch/retry', [MilcomObjectiveController::class, 'retry'])
        ->name('api.milcom.objectives.dispatch.retry');
    Route::post('/settings', [MilcomSettingsController::class, 'update'])
        ->middleware('api.session-only')
        ->name('api.milcom.settings.update');
});
