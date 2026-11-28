<?php

use App\Modules\Progress\Http\Controllers\PlaysController;
use Illuminate\Support\Facades\Route;

// Progress module routes (loaded with the `web` middleware group by ProgressServiceProvider).
// PRD §10: GET /plays, My plays (auth).

Route::get('/plays', PlaysController::class)->middleware('auth')->name('plays');
