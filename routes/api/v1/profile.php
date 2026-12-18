<?php

use App\Http\Controllers\API\V1\Member\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/me', [ProfileController::class, 'show'])
    ->middleware('api.scope:profile:read')
    ->name('profile.show');
