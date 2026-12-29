<?php

use App\Http\Controllers\API\V1\Member\AlertActivityController;
use App\Http\Controllers\API\V1\Member\AlertController;
use App\Http\Controllers\API\V1\Member\AlertSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/alerts/settings', [AlertSettingsController::class, 'show'])
    ->middleware('api.scope:alerts:read')
    ->name('alerts.settings.show');
Route::put('/alerts/settings', [AlertSettingsController::class, 'update'])
    ->middleware('api.scope:alerts:write')
    ->name('alerts.settings.update');

Route::get('/alerts/activity', [AlertActivityController::class, 'index'])
    ->middleware('api.scope:alerts:read')
    ->name('alerts.activity.index');
Route::patch('/alerts/activity/{alertDelivery}/read', [AlertActivityController::class, 'markRead'])
    ->whereNumber('alertDelivery')
    ->middleware('api.scope:alerts:write')
    ->name('alerts.activity.read');

Route::post('/alerts/preview', [AlertController::class, 'preview'])
    ->middleware('api.scope:alerts:write')
    ->name('alerts.preview');
Route::post('/alerts/test', [AlertController::class, 'testDraft'])
    ->middleware('api.scope:alerts:write')
    ->name('alerts.test-draft');

Route::get('/alerts', [AlertController::class, 'index'])
    ->middleware('api.scope:alerts:read')
    ->name('alerts.index');
Route::post('/alerts', [AlertController::class, 'store'])
    ->middleware('api.scope:alerts:write')
    ->name('alerts.store');
Route::put('/alerts/{alertSubscription}', [AlertController::class, 'update'])
    ->whereNumber('alertSubscription')
    ->middleware('api.scope:alerts:write')
    ->name('alerts.update');
Route::patch('/alerts/{alertSubscription}/status', [AlertController::class, 'updateStatus'])
    ->whereNumber('alertSubscription')
    ->middleware('api.scope:alerts:write')
    ->name('alerts.status');
Route::post('/alerts/{alertSubscription}/test', [AlertController::class, 'test'])
    ->whereNumber('alertSubscription')
    ->middleware('api.scope:alerts:write')
    ->name('alerts.test');
Route::delete('/alerts/{alertSubscription}', [AlertController::class, 'destroy'])
    ->whereNumber('alertSubscription')
    ->middleware('api.scope:alerts:write')
    ->name('alerts.destroy');
