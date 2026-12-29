<?php

use App\Http\Controllers\API\V1\Accounts\AccountController;
use App\Http\Controllers\API\V1\Accounts\AccountStatementController;
use App\Http\Controllers\API\V1\Accounts\AccountTransferController;
use App\Http\Controllers\API\V1\Accounts\AutoWithdrawController;
use App\Http\Controllers\API\V1\Accounts\MemberTransferController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

/*
| Member banking. `GET /accounts` and `POST /accounts/{account}/deposit-request` predate this
| file and stay in routes/api/member.php with their original response shapes.
*/

Route::prefix('accounts')->name('accounts.')->group(function (): void {
    Route::post('/', [AccountController::class, 'store'])
        ->middleware('api.scope:accounts:write')
        ->name('store');

    Route::post('/transfers', [AccountTransferController::class, 'store'])
        ->middleware(['api.scope:accounts:write', BlockWhenPWDown::class, 'throttle:account-transfers', 'api.idempotent:required'])
        ->name('transfers.store');

    Route::get('/auto-withdraw', [AutoWithdrawController::class, 'show'])
        ->middleware('api.scope:accounts:read')
        ->name('auto-withdraw.show');
    Route::put('/auto-withdraw', [AutoWithdrawController::class, 'update'])
        ->middleware('api.scope:accounts:write')
        ->name('auto-withdraw.update');

    Route::get('/{account}', [AccountController::class, 'show'])
        ->whereNumber('account')
        ->middleware('api.scope:accounts:read')
        ->name('show');
    Route::get('/{account}/transactions', [AccountController::class, 'transactions'])
        ->whereNumber('account')
        ->middleware('api.scope:accounts:read')
        ->name('transactions.index');
    Route::delete('/{account}', [AccountController::class, 'destroy'])
        ->whereNumber('account')
        ->middleware('api.scope:accounts:write')
        ->name('destroy');
});

Route::prefix('member-transfers')->name('member-transfers.')->group(function (): void {
    Route::get('/', [MemberTransferController::class, 'index'])
        ->middleware('api.scope:accounts:read')
        ->name('index');
    Route::get('/recipients', [MemberTransferController::class, 'recipients'])
        ->middleware('api.scope:accounts:read')
        ->name('recipients');
    Route::post('/{memberTransfer}/accept', [MemberTransferController::class, 'accept'])
        ->whereNumber('memberTransfer')
        ->middleware(['api.scope:accounts:write', 'api.idempotent'])
        ->name('accept');
    Route::post('/{memberTransfer}/decline', [MemberTransferController::class, 'decline'])
        ->whereNumber('memberTransfer')
        ->middleware(['api.scope:accounts:write', 'api.idempotent'])
        ->name('decline');
    Route::post('/{memberTransfer}/cancel', [MemberTransferController::class, 'cancel'])
        ->whereNumber('memberTransfer')
        ->middleware(['api.scope:accounts:write', 'api.idempotent'])
        ->name('cancel');
});

Route::prefix('account-statements')->name('account-statements.')->group(function (): void {
    Route::get('/', [AccountStatementController::class, 'index'])
        ->middleware('api.scope:accounts:read')
        ->name('index');
    Route::post('/exports', [AccountStatementController::class, 'storeExport'])
        ->middleware(['api.scope:accounts:write', 'throttle:5,1'])
        ->name('exports.store');
    Route::get('/exports/{statementExport}', [AccountStatementController::class, 'showExport'])
        ->middleware('api.scope:accounts:read')
        ->name('exports.show');
    Route::get('/exports/{statementExport}/download', [AccountStatementController::class, 'downloadExport'])
        ->middleware('api.scope:accounts:read')
        ->name('exports.download');
});
