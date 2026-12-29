<?php

use App\Http\Controllers\API\V1\Programs\LoanController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

Route::get('/loans', [LoanController::class, 'index'])
    ->middleware('api.scope:loans:read')
    ->name('loans.index');

Route::post('/loans/applications', [LoanController::class, 'storeApplication'])
    ->middleware(['api.scope:loans:write', BlockWhenPWDown::class, 'api.idempotent:required'])
    ->name('loans.applications.store');

Route::get('/loans/{loan}', [LoanController::class, 'show'])
    ->whereNumber('loan')
    ->middleware('api.scope:loans:read')
    ->name('loans.show');

Route::post('/loans/{loan}/payments', [LoanController::class, 'storePayment'])
    ->whereNumber('loan')
    ->middleware(['api.scope:loans:write', BlockWhenPWDown::class, 'api.idempotent:required'])
    ->name('loans.payments.store');
