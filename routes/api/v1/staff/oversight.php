<?php

use App\Http\Controllers\API\V1\Staff\Oversight\AuditController;
use App\Http\Controllers\API\V1\Staff\Oversight\AuditLogController;
use App\Http\Controllers\API\V1\Staff\Oversight\AuditRuleController;
use App\Http\Controllers\API\V1\Staff\Oversight\CityBuildAuditController;
use App\Http\Controllers\API\V1\Staff\Oversight\WorkQueueController;
use Illuminate\Support\Facades\Route;

/*
| Staff oversight: audits, audit rules, the staff work queue and audit logs.
| Mirrors routes/admin/audits.php and the work queue in routes/admin/core.php.
*/

Route::middleware(['api.scope:staff-oversight:read', 'can:view-audits'])->group(function (): void {
    Route::get('/audits', [AuditController::class, 'index'])->name('audits.index');
    Route::get('/audits/city-builds', [CityBuildAuditController::class, 'index'])->name('audits.city-builds.index');
    Route::get('/audits/rules', [AuditRuleController::class, 'index'])->name('audit-rules.index');
    Route::get('/audits/rules/{auditRule}', [AuditRuleController::class, 'show'])
        ->whereNumber('auditRule')
        ->name('audit-rules.show');
    Route::get('/audits/rules/{auditRule}/violations', [AuditRuleController::class, 'violations'])
        ->whereNumber('auditRule')
        ->name('audit-rules.violations');
});

Route::middleware(['api.scope:staff-oversight:write', 'can:manage-audits'])->group(function (): void {
    Route::post('/audits/rules', [AuditRuleController::class, 'store'])->name('audit-rules.store');
    Route::post('/audits/rules/preview', [AuditRuleController::class, 'preview'])->name('audit-rules.preview');
    Route::put('/audits/rules/{auditRule}', [AuditRuleController::class, 'update'])
        ->whereNumber('auditRule')
        ->name('audit-rules.update');
    Route::delete('/audits/rules/{auditRule}', [AuditRuleController::class, 'destroy'])
        ->whereNumber('auditRule')
        ->name('audit-rules.destroy');
    Route::post('/audits/run', [AuditController::class, 'run'])->name('audits.run');
    Route::post('/audits/notify', [AuditController::class, 'notify'])->name('audits.notify');
    Route::post('/audits/city-builds/recommendations', [CityBuildAuditController::class, 'regenerateAll'])
        ->name('audits.city-builds.recommendations.regenerate-all');
    Route::post('/audits/city-builds/{nation}/recommendation', [CityBuildAuditController::class, 'regenerate'])
        ->whereNumber('nation')
        ->name('audits.city-builds.recommendations.regenerate');
    Route::patch('/audits/results/{auditResult}/remediation', [AuditController::class, 'updateRemediation'])
        ->whereNumber('auditResult')
        ->name('audits.results.remediation');
});

/*
| The work queue has no single permission: the admin page opens for anyone who may see at least
| one kind of work, and only shows those kinds. The list below is every permission that unlocks
| a kind of work the API exposes; WorkQueueRequest then applies the per-kind filtering.
*/
Route::get('/work-queue', [WorkQueueController::class, 'index'])
    ->middleware([
        'api.scope:staff-oversight:read',
        'api.permission:view-applications,view-city-grants,view-grants,view-loans,manage-accounts,view-war-aid,view-rebuilding,view-milcom-operations,manage-war-room',
    ])
    ->name('work-queue.index');

Route::get('/audit-logs', [AuditLogController::class, 'index'])
    ->middleware(['api.scope:staff-oversight:read', 'can:view-diagnostic-info'])
    ->name('audit-logs.index');
