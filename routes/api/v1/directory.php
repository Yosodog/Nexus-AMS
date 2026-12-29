<?php

use App\Http\Controllers\API\V1\Member\DirectoryController;
use Illuminate\Support\Facades\Route;

Route::get('/nations', [DirectoryController::class, 'nations'])
    ->middleware('api.scope:directory:read')
    ->name('directory.nations.index');
Route::get('/nations/{nation}', [DirectoryController::class, 'nation'])
    ->whereNumber('nation')
    ->middleware('api.scope:directory:read')
    ->name('directory.nations.show');
Route::get('/alliances', [DirectoryController::class, 'alliances'])
    ->middleware('api.scope:directory:read')
    ->name('directory.alliances.index');
Route::get('/alliances/{alliance}', [DirectoryController::class, 'alliance'])
    ->whereNumber('alliance')
    ->middleware('api.scope:directory:read')
    ->name('directory.alliances.show');
