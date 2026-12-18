<?php

use App\Http\Controllers\API\V1\Staff\People\ApplicationController;
use App\Http\Controllers\API\V1\Staff\People\MemberController;
use App\Http\Controllers\API\V1\Staff\People\MemberInactivityExceptionController;
use App\Http\Controllers\API\V1\Staff\People\RecruitmentController;
use App\Http\Controllers\API\V1\Staff\People\RoleController;
use App\Http\Controllers\API\V1\Staff\People\UserController;
use Illuminate\Support\Facades\Route;

/*
| Staff "people" endpoints: members, users, roles, applications and recruitment.
| Loaded under /api/v1/admin with the name prefix api.v1.staff. and the staff middleware stack.
|
| Users and roles are read-only here on purpose. Application settings, recruitment settings,
| the recruitment cohort reset and the recruitment test send stay on the website.
*/

// Members
Route::get('/members', [MemberController::class, 'index'])
    ->middleware(['can:view-members', 'api.scope:staff-people:read'])
    ->name('members.list');
Route::get('/members/{nation}', [MemberController::class, 'show'])
    ->whereNumber('nation')
    ->middleware(['can:view-members', 'api.scope:staff-people:read'])
    ->name('members.show');

// The exception policy needs both permissions, exactly like the admin page.
Route::middleware(['can:view-members', 'can:manage-member-exceptions', 'api.scope:staff-people:write'])->group(function (): void {
    Route::post('/members/{nation}/inactivity-exceptions', [MemberInactivityExceptionController::class, 'store'])
        ->whereNumber('nation')
        ->name('members.inactivity-exceptions.store');
    Route::put('/members/{nation}/inactivity-exceptions/{memberInactivityException}', [MemberInactivityExceptionController::class, 'update'])
        ->whereNumber(['nation', 'memberInactivityException'])
        ->scopeBindings()
        ->name('members.inactivity-exceptions.update');
    Route::delete('/members/{nation}/inactivity-exceptions/{memberInactivityException}', [MemberInactivityExceptionController::class, 'destroy'])
        ->whereNumber(['nation', 'memberInactivityException'])
        ->scopeBindings()
        ->name('members.inactivity-exceptions.destroy');
});

// Users (read-only)
Route::get('/users', [UserController::class, 'index'])
    ->middleware(['can:view-users', 'api.scope:staff-people:read'])
    ->name('users.index');
Route::get('/users/{user}', [UserController::class, 'show'])
    ->whereNumber('user')
    ->middleware(['can:view-users', 'api.scope:staff-people:read'])
    ->name('users.show');

// Roles (read-only)
Route::get('/roles', [RoleController::class, 'index'])
    ->middleware(['can:view-roles', 'api.scope:staff-people:read'])
    ->name('roles.index');
Route::get('/roles/{role}', [RoleController::class, 'show'])
    ->whereNumber('role')
    ->middleware(['can:view-roles', 'api.scope:staff-people:read'])
    ->name('roles.show');

// Applications
Route::get('/applications', [ApplicationController::class, 'index'])
    ->middleware(['can:view-applications', 'api.scope:staff-people:read'])
    ->name('applications.index');
Route::get('/applications/{application}', [ApplicationController::class, 'show'])
    ->whereNumber('application')
    ->middleware(['can:view-applications', 'api.scope:staff-people:read'])
    ->name('applications.show');
Route::post('/applications/{application}/cancel', [ApplicationController::class, 'cancel'])
    ->whereNumber('application')
    ->middleware(['can:manage-applications', 'api.scope:staff-people:write'])
    ->name('applications.cancel');

// Recruitment
Route::get('/recruitment', [RecruitmentController::class, 'show'])
    ->middleware(['can:view-recruitment', 'api.scope:staff-people:read'])
    ->name('recruitment.show');

Route::middleware(['can:manage-recruitment', 'api.scope:staff-people:write'])->group(function (): void {
    Route::post('/recruitment/messages', [RecruitmentController::class, 'storeMessage'])
        ->name('recruitment.messages.store');
    Route::put('/recruitment/messages/{message}', [RecruitmentController::class, 'updateMessage'])
        ->whereNumber('message')
        ->name('recruitment.messages.update');
    Route::delete('/recruitment/messages/{message}', [RecruitmentController::class, 'destroyMessage'])
        ->whereNumber('message')
        ->name('recruitment.messages.destroy');
    Route::post('/recruitment/messages/{message}/toggle', [RecruitmentController::class, 'toggleMessage'])
        ->whereNumber('message')
        ->name('recruitment.messages.toggle');
});
