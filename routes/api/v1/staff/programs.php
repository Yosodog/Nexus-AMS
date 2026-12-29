<?php

use App\Http\Controllers\API\V1\Staff\Programs\CityGrantController;
use App\Http\Controllers\API\V1\Staff\Programs\CityGrantRequestController;
use App\Http\Controllers\API\V1\Staff\Programs\DirectDepositController;
use App\Http\Controllers\API\V1\Staff\Programs\GrantApplicationController;
use App\Http\Controllers\API\V1\Staff\Programs\GrantController;
use App\Http\Controllers\API\V1\Staff\Programs\GrowthCircleController;
use App\Http\Controllers\API\V1\Staff\Programs\LoanController;
use App\Http\Controllers\API\V1\Staff\Programs\LotteryController;
use App\Http\Controllers\API\V1\Staff\Programs\MarketController;
use App\Http\Controllers\API\V1\Staff\Programs\MMRController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

/*
| Staff "aid programs" endpoints: grants, city grants, loans, direct deposit, growth circles,
| MMR, the alliance market and the lottery.
| Loaded under /api/v1/admin with the name prefix api.v1.staff. and the staff middleware stack.
|
| Each route carries the permission its admin page enforces. Program settings (grant approvals,
| loan applications and interest, direct deposit and growth circle tax bracket IDs, the MMR
| assistant, the lottery configuration) stay on the website, as do the bulk city grant and MMR tools.
|
| Routes that credit a member's account, change what a member owes or set what members are paid
| without a further approval are dangerous: the three approvals, loan corrections, marking a loan
| paid, direct deposit brackets, and market prices, caps and availability. They also need the site
| switch, the staff-finance:payouts scope and an Idempotency-Key.
*/

// Grants
Route::middleware(['can:view-grants', 'api.scope:staff-programs:read'])->group(function (): void {
    Route::get('/grants', [GrantController::class, 'index'])->name('grants.index');
    Route::get('/grants/{grant}', [GrantController::class, 'show'])
        ->whereNumber('grant')
        ->name('grants.show');
    Route::get('/grant-applications', [GrantApplicationController::class, 'index'])->name('grant-applications.index');
});

Route::middleware(['can:manage-grants', 'api.scope:staff-programs:write'])->group(function (): void {
    Route::post('/grants', [GrantController::class, 'store'])->name('grants.store');
    Route::put('/grants/{grant}', [GrantController::class, 'update'])
        ->whereNumber('grant')
        ->name('grants.update');
    Route::post('/grants/{grant}/toggle', [GrantController::class, 'toggle'])
        ->whereNumber('grant')
        ->name('grants.toggle');
    Route::post('/grant-applications/{application}/approve', [GrantApplicationController::class, 'approve'])
        ->whereNumber('application')
        ->middleware([BlockWhenPWDown::class, 'api.dangerous', 'api.idempotent:required'])
        ->name('grant-applications.approve');
    Route::post('/grant-applications/{application}/deny', [GrantApplicationController::class, 'deny'])
        ->whereNumber('application')
        ->middleware(BlockWhenPWDown::class)
        ->name('grant-applications.deny');
});

// City grants
Route::middleware(['can:view-city-grants', 'api.scope:staff-programs:read'])->group(function (): void {
    Route::get('/city-grants', [CityGrantController::class, 'index'])->name('city-grants.index');
    Route::get('/city-grant-requests', [CityGrantRequestController::class, 'index'])->name('city-grant-requests.index');
});

Route::middleware(['can:manage-city-grants', 'api.scope:staff-programs:write'])->group(function (): void {
    Route::post('/city-grants', [CityGrantController::class, 'store'])->name('city-grants.store');
    Route::put('/city-grants/{city_grant}', [CityGrantController::class, 'update'])
        ->whereNumber('city_grant')
        ->name('city-grants.update');
    Route::post('/city-grant-requests/{CityGrantRequest}/approve', [CityGrantRequestController::class, 'approve'])
        ->whereNumber('CityGrantRequest')
        ->middleware(['api.dangerous', 'api.idempotent:required'])
        ->name('city-grant-requests.approve');
    Route::post('/city-grant-requests/{CityGrantRequest}/deny', [CityGrantRequestController::class, 'deny'])
        ->whereNumber('CityGrantRequest')
        ->name('city-grant-requests.deny');
});

// Loans
Route::middleware(['can:view-loans', 'api.scope:staff-programs:read'])->group(function (): void {
    Route::get('/loans', [LoanController::class, 'index'])->name('loans.index');
    Route::get('/loans/{loan}', [LoanController::class, 'show'])
        ->whereNumber('loan')
        ->name('loans.show');
});

Route::middleware(['can:manage-loans', 'api.scope:staff-programs:write'])->group(function (): void {
    Route::post('/loans/{loan}/approve', [LoanController::class, 'approve'])
        ->whereNumber('loan')
        ->middleware([BlockWhenPWDown::class, 'api.dangerous', 'api.idempotent:required'])
        ->name('loans.approve');
    Route::post('/loans/{loan}/deny', [LoanController::class, 'deny'])
        ->whereNumber('loan')
        ->middleware(BlockWhenPWDown::class)
        ->name('loans.deny');
    Route::put('/loans/{loan}', [LoanController::class, 'update'])
        ->whereNumber('loan')
        ->middleware(['api.dangerous', 'api.idempotent:required'])
        ->name('loans.update');
    Route::post('/loans/{loan}/mark-paid', [LoanController::class, 'markPaid'])
        ->whereNumber('loan')
        ->middleware([BlockWhenPWDown::class, 'api.dangerous', 'api.idempotent:required'])
        ->name('loans.mark-paid');
});

// Direct deposit. The admin page lives on the accounts dashboard, so reading needs an accounts
// permission as well as view-dd.
Route::get('/direct-deposit', [DirectDepositController::class, 'show'])
    ->middleware(['api.permission:view-accounts,manage-accounts', 'can:view-dd', 'api.scope:staff-programs:read'])
    ->name('direct-deposit.show');

Route::middleware(['can:manage-dd', 'api.scope:staff-programs:write', 'api.dangerous', 'api.idempotent:required'])->group(function (): void {
    Route::post('/direct-deposit/brackets', [DirectDepositController::class, 'storeBracket'])
        ->name('direct-deposit.brackets.store');
    Route::put('/direct-deposit/brackets', [DirectDepositController::class, 'updateBrackets'])
        ->name('direct-deposit.brackets.update');
    Route::delete('/direct-deposit/brackets', [DirectDepositController::class, 'destroyBrackets'])
        ->name('direct-deposit.brackets.destroy');
});

// Growth circles
Route::middleware(['can:view-growth-circles', 'api.scope:staff-programs:read'])->group(function (): void {
    Route::get('/growth-circles', [GrowthCircleController::class, 'index'])->name('growth-circles.index');
    Route::get('/growth-circles/history', [GrowthCircleController::class, 'history'])->name('growth-circles.history');
});

Route::middleware(['can:manage-growth-circles', 'api.scope:staff-programs:write', BlockWhenPWDown::class])->group(function (): void {
    Route::post('/growth-circles/enrollments/{nation}/disenroll', [GrowthCircleController::class, 'disenroll'])
        ->whereNumber('nation')
        ->name('growth-circles.enrollments.disenroll');
    // Re-applying a bracket is a recovery tool: it needs both permissions, exactly like the admin page.
    Route::post('/growth-circles/enrollments/{nation}/reapply-bracket', [GrowthCircleController::class, 'reapplyBracket'])
        ->whereNumber('nation')
        ->middleware('can:view-diagnostic-info')
        ->name('growth-circles.enrollments.reapply-bracket');
});

// MMR
Route::get('/mmr', [MMRController::class, 'index'])
    ->middleware(['can:view-mmr', 'api.scope:staff-programs:read'])
    ->name('mmr.show');

Route::middleware(['can:manage-mmr', 'api.scope:staff-programs:write'])->group(function (): void {
    Route::post('/mmr/tiers', [MMRController::class, 'storeTier'])->name('mmr.tiers.store');
    Route::put('/mmr/tiers', [MMRController::class, 'updateTiers'])->name('mmr.tiers.update');
    Route::delete('/mmr/tiers', [MMRController::class, 'destroyTier'])->name('mmr.tiers.destroy');
    Route::put('/mmr/weights', [MMRController::class, 'updateWeights'])->name('mmr.weights.update');
});

// Alliance market
Route::get('/market', [MarketController::class, 'index'])
    ->middleware(['can:view-market', 'api.scope:staff-programs:read'])
    ->name('market.show');

Route::middleware(['can:manage-market', 'api.scope:staff-programs:write', 'api.dangerous', 'api.idempotent:required'])->group(function (): void {
    Route::post('/market/resources/{marketResource}/toggle', [MarketController::class, 'toggle'])
        ->whereNumber('marketResource')
        ->name('market.resources.toggle');
    Route::put('/market/resources/{marketResource}', [MarketController::class, 'update'])
        ->whereNumber('marketResource')
        ->name('market.resources.update');
});

// Lottery (read-only)
Route::get('/lottery', [LotteryController::class, 'show'])
    ->middleware(['api.permission:view-lottery,manage-lottery', 'api.scope:staff-programs:read'])
    ->name('lottery.show');
