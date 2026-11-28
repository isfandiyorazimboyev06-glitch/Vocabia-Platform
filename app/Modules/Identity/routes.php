<?php

use App\Modules\Identity\Http\Controllers\GoogleAuthController;
use App\Modules\Identity\Http\Controllers\LogoutController;
use Illuminate\Support\Facades\Route;

// Identity module routes (PRD §10). Loaded with the `web` middleware group by
// IdentityServiceProvider.

Route::middleware('guest')->group(function () {
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->name('auth.google.callback');
});

Route::post('/logout', LogoutController::class)->name('logout');
