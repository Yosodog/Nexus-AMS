<?php

use App\Http\Controllers\API\V1\Staff\Finance\AccountController;
use App\Http\Controllers\API\V1\Staff\Finance\ManualDisbursementController;
use App\Http\Controllers\API\V1\Staff\Finance\MemberTransferController;
use App\Http\Controllers\API\V1\Staff\Finance\OffshoreController;
use App\Http\Controllers\API\V1\Staff\Finance\PayrollController;
use App\Http\Controllers\API\V1\Staff\Finance\ReportController;
use App\Http\Controllers\API\V1\Staff\Finance\WithdrawalController;
use App\Http\Middleware\BlockWhenPWDown;
use Illuminate\Support\Facades\Route;

/*
| Staff bank endpoints. Loaded under /api/v1/admin with the staff middleware stack.
|
| Every route names the role permission the matching admin page enforces. Routes that pay
| money out of the bank or change a balance also carry `api.dangerous` (site setting plus
| the staff-finance:payouts scope) and `api.idempotent:required`.
*/

$read = 'api.scope:staff-finance:read';
$write = 'api.scope:staff-finance:write';
$dangerous = [$write, 'api.dangerous', 'api.idempotent:required'];
$dangerousGameApi = [$write, 'api.dangerous', BlockWhenPWDown::class, 'api.idempotent:required'];

// Accounts
Route::get('/accounts', [AccountController::class, 'index'])
    ->middleware(['api.permission:view-accounts,manage-accounts', $read])
    ->name('accounts.index');
Route::get('/accounts/{account}', [AccountController::class, 'show'])
    ->middleware(['can:view-accounts', $read])
    ->whereNumber('account')
    ->name('accounts.show');
Route::get('/accounts/{account}/transactions', [AccountController::class, 'transactions'])
    ->middleware(['can:view-accounts', $read])
    ->whereNumber('account')
    ->name('accounts.transactions.index');
Route::get('/accounts/{account}/adjustments', [AccountController::class, 'adjustments'])
    ->middleware(['can:view-accounts', $read])
    ->whereNumber('account')
    ->name('accounts.adjustments.index');
Route::post('/accounts/{account}/freeze', [AccountController::class, 'freeze'])
    ->middleware(['can:manage-accounts', $write])
    ->whereNumber('account')
    ->name('accounts.freeze');
Route::post('/accounts/{account}/unfreeze', [AccountController::class, 'unfreeze'])
    ->middleware(['can:manage-accounts', $write])
    ->whereNumber('account')
    ->name('accounts.unfreeze');
Route::post('/accounts/{account}/adjustments', [AccountController::class, 'adjust'])
    ->middleware(['can:manage-accounts', ...$dangerous])
    ->whereNumber('account')
    ->name('accounts.adjustments.store');

// Transactions
Route::post('/transactions/{transaction}/refund', [WithdrawalController::class, 'refund'])
    ->middleware(['can:manage-accounts', ...$dangerousGameApi])
    ->whereNumber('transaction')
    ->name('transactions.refund');
Route::post('/transactions/{transaction}/unstuck-refund', [WithdrawalController::class, 'unstuckRefund'])
    ->middleware(['can:manage-accounts', ...$dangerousGameApi])
    ->whereNumber('transaction')
    ->name('transactions.unstuck-refund');

// Withdrawals
Route::get('/withdrawals', [WithdrawalController::class, 'index'])
    ->middleware(['can:manage-accounts', $read])
    ->name('withdrawals.index');
Route::post('/withdrawals/{transaction}/approve', [WithdrawalController::class, 'approve'])
    ->middleware(['can:manage-accounts', ...$dangerous])
    ->whereNumber('transaction')
    ->name('withdrawals.approve');
Route::post('/withdrawals/{transaction}/deny', [WithdrawalController::class, 'deny'])
    ->middleware(['can:manage-accounts', $write])
    ->whereNumber('transaction')
    ->name('withdrawals.deny');
Route::post('/withdrawals/{transaction}/reconcile', [WithdrawalController::class, 'reconcile'])
    ->middleware(['can:manage-accounts', 'can:view-diagnostic-info', ...$dangerous])
    ->whereNumber('transaction')
    ->name('withdrawals.reconcile');

// Offshores
Route::get('/offshores', [OffshoreController::class, 'index'])
    ->middleware(['can:view-offshores', $read])
    ->name('offshores.index');
Route::post('/offshores/main-bank/refresh', [OffshoreController::class, 'refreshMainBank'])
    ->middleware(['can:manage-offshores', $write, BlockWhenPWDown::class])
    ->name('offshores.main-bank.refresh');
Route::post('/offshores/transfers', [OffshoreController::class, 'transfer'])
    ->middleware(['can:manage-offshores', ...$dangerousGameApi])
    ->name('offshores.transfers.store');
Route::post('/offshores/{offshore}/refresh', [OffshoreController::class, 'refresh'])
    ->middleware(['can:manage-offshores', $write, BlockWhenPWDown::class])
    ->whereNumber('offshore')
    ->name('offshores.refresh');
Route::post('/offshores/{offshore}/sweep', [OffshoreController::class, 'sweep'])
    ->middleware(['can:manage-offshores', ...$dangerousGameApi])
    ->whereNumber('offshore')
    ->name('offshores.sweep');

// Manual disbursements
Route::post('/manual-disbursements/grants', [ManualDisbursementController::class, 'grant'])
    ->middleware(['can:manage-manual-disbursements', 'can:manage-grants', ...$dangerousGameApi])
    ->name('manual-disbursements.grants');
Route::post('/manual-disbursements/city-grants', [ManualDisbursementController::class, 'cityGrant'])
    ->middleware(['can:manage-manual-disbursements', 'can:manage-city-grants', ...$dangerousGameApi])
    ->name('manual-disbursements.city-grants');
Route::post('/manual-disbursements/loans', [ManualDisbursementController::class, 'loan'])
    ->middleware(['can:manage-manual-disbursements', 'can:manage-loans', ...$dangerousGameApi])
    ->name('manual-disbursements.loans');
Route::post('/manual-disbursements/war-aid', [ManualDisbursementController::class, 'warAid'])
    ->middleware(['can:manage-manual-disbursements', 'can:manage-war-aid', ...$dangerousGameApi])
    ->name('manual-disbursements.war-aid');

// Reports
Route::get('/taxes', [ReportController::class, 'taxes'])
    ->middleware(['can:view-taxes', $read])
    ->name('taxes.show');
Route::get('/finance', [ReportController::class, 'ledger'])
    ->middleware(['can:view-financial-reports', $read])
    ->name('finance.index');
Route::get('/finance/days/{date}', [ReportController::class, 'day'])
    ->middleware(['can:view-financial-reports', $read])
    ->name('finance.days.show');

// Payroll
Route::get('/payroll', [PayrollController::class, 'index'])
    ->middleware(['can:view_payroll', $read])
    ->name('payroll.index');
Route::post('/payroll/grades', [PayrollController::class, 'storeGrade'])
    ->middleware(['can:edit_payroll', ...$dangerous])
    ->name('payroll.grades.store');
Route::put('/payroll/grades/{payrollGrade}', [PayrollController::class, 'updateGrade'])
    ->middleware(['can:edit_payroll', ...$dangerous])
    ->whereNumber('payrollGrade')
    ->name('payroll.grades.update');
Route::delete('/payroll/grades/{payrollGrade}', [PayrollController::class, 'destroyGrade'])
    ->middleware(['can:edit_payroll', ...$dangerous])
    ->whereNumber('payrollGrade')
    ->name('payroll.grades.destroy');
Route::post('/payroll/members', [PayrollController::class, 'storeMember'])
    ->middleware(['can:edit_payroll', ...$dangerous])
    ->name('payroll.members.store');
Route::put('/payroll/members/{payrollMember}', [PayrollController::class, 'updateMember'])
    ->middleware(['can:edit_payroll', ...$dangerous])
    ->whereNumber('payrollMember')
    ->name('payroll.members.update');
Route::delete('/payroll/members/{payrollMember}', [PayrollController::class, 'destroyMember'])
    ->middleware(['can:edit_payroll', ...$dangerous])
    ->whereNumber('payrollMember')
    ->name('payroll.members.destroy');

// Member transfers
Route::get('/member-transfers/{memberTransfer}', [MemberTransferController::class, 'show'])
    ->middleware(['can:manage-accounts', $read])
    ->whereNumber('memberTransfer')
    ->name('member-transfers.show');
Route::post('/member-transfers/{memberTransfer}/cancel', [MemberTransferController::class, 'cancel'])
    ->middleware(['can:manage-accounts', $write])
    ->whereNumber('memberTransfer')
    ->name('member-transfers.cancel');
