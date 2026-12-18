<?php

use App\Http\Controllers\API\V1\Staff\Content\PageController;
use Illuminate\Support\Facades\Route;

/*
| Custom pages. Mirrors routes/admin/customization.php, without the preview and image upload.
*/

Route::middleware(['api.scope:staff-content:read', 'can:manage-custom-pages'])->group(function (): void {
    Route::get('/pages', [PageController::class, 'index'])->name('pages.index');
    Route::get('/pages/{page}', [PageController::class, 'show'])->whereNumber('page')->name('pages.show');
    Route::get('/pages/{page}/versions', [PageController::class, 'versions'])->whereNumber('page')->name('pages.versions');
});

Route::middleware(['api.scope:staff-content:write', 'can:manage-custom-pages'])->group(function (): void {
    Route::post('/pages', [PageController::class, 'store'])->name('pages.store');
    Route::post('/pages/{page}/draft', [PageController::class, 'saveDraft'])->whereNumber('page')->name('pages.draft');
    Route::post('/pages/{page}/publish', [PageController::class, 'publish'])->whereNumber('page')->name('pages.publish');
    Route::post('/pages/{page}/unpublish', [PageController::class, 'unpublish'])->whereNumber('page')->name('pages.unpublish');
    Route::post('/pages/{page}/restore', [PageController::class, 'restore'])->whereNumber('page')->name('pages.restore');
});
