<?php

use App\Support\Api\ApiRouteStack;
use Illuminate\Support\Facades\Route;

/*
| Public API v1. Every route here is reachable with a personal access token.
|
| Rules for every route in these files:
|   - name it (the name is the key for its entry in resources/api-docs)
|   - give it exactly one `api.scope:` middleware
|   - staff routes also carry a `can:` permission, the same one the admin page uses
|   - money-moving staff routes carry `api.dangerous` and `api.idempotent:required`
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware(ApiRouteStack::member())->group(function (): void {
        require __DIR__.'/v1/meta.php';
        require __DIR__.'/v1/profile.php';
        require __DIR__.'/v1/accounts.php';
        require __DIR__.'/v1/loans.php';
        require __DIR__.'/v1/grants.php';
        require __DIR__.'/v1/programs.php';
        require __DIR__.'/v1/market.php';
        require __DIR__.'/v1/audits.php';
        require __DIR__.'/v1/defense.php';
        require __DIR__.'/v1/alerts.php';
        require __DIR__.'/v1/directory.php';
    });

    Route::prefix('admin')->name('staff.')->middleware(ApiRouteStack::staff())->group(function (): void {
        require __DIR__.'/v1/staff/people.php';
        require __DIR__.'/v1/staff/finance.php';
        require __DIR__.'/v1/staff/programs.php';
        require __DIR__.'/v1/staff/military.php';
        require __DIR__.'/v1/staff/oversight.php';
        require __DIR__.'/v1/staff/content.php';
    });
});
