<?php

use App\Modules\Gameplay\Http\Controllers\RunController;
use Illuminate\Support\Facades\Route;

// Gameplay module routes (PRD §10). JSON endpoints for the play screen; loaded with the
// `web` group (session, CSRF, guest token). Quizzes bind by ULID (public URLs).

Route::post('/q/{quiz:ulid}/runs', [RunController::class, 'start'])
    ->middleware('throttle:run-starts')
    ->name('runs.start');

Route::post('/runs/{run}/answers', [RunController::class, 'answer'])->name('runs.answer');
Route::post('/runs/{run}/submit', [RunController::class, 'submit'])->name('runs.submit');
