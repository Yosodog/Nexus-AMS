<?php

use App\Http\Controllers\API\V1\Member\AuditController;
use App\Http\Controllers\API\V1\Member\BuildRecommendationController;
use Illuminate\Support\Facades\Route;

Route::get('/audits', [AuditController::class, 'index'])
    ->middleware('api.scope:audits:read')
    ->name('audits.index');
Route::post('/audits/results/{auditResult}/acknowledge', [AuditController::class, 'acknowledge'])
    ->whereNumber('auditResult')
    ->middleware('api.scope:audits:write')
    ->name('audits.results.acknowledge');
Route::post('/audits/results/{auditResult}/snooze', [AuditController::class, 'snooze'])
    ->whereNumber('auditResult')
    ->middleware('api.scope:audits:write')
    ->name('audits.results.snooze');

Route::get('/build-recommendation', [BuildRecommendationController::class, 'show'])
    ->middleware('api.scope:audits:read')
    ->name('build-recommendation.show');
Route::post('/build-recommendation/regenerate', [BuildRecommendationController::class, 'regenerate'])
    ->middleware(['api.scope:audits:write', 'throttle:build-recommendation-regeneration'])
    ->name('build-recommendation.regenerate');
