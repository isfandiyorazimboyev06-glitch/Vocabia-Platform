<?php

use App\Modules\Quizzes\Http\Controllers\QuizController;
use App\Modules\Quizzes\Http\Controllers\QuizLifecycleController;
use App\Modules\Quizzes\Http\Controllers\StudioController;
use Illuminate\Support\Facades\Route;

// Quizzes module routes: Creator Studio (PRD §10). Signed-in only; per-quiz routes are
// creator-only and status-dependent (QuizPolicy). Loaded with the `web` group.
// GET /studio/quizzes/{quiz}/stats belongs to Analytics.

// The numeric id is limited to a valid bigint: anything else is a 404 (PostgreSQL would
// otherwise fail comparing a bigint column with text).
Route::middleware('auth')->prefix('studio')->name('studio.')->where(['quiz' => '[0-9]{1,18}'])->group(function () {
    Route::get('/', StudioController::class)->name('index');

    Route::get('/quizzes/create', [QuizController::class, 'create'])->name('quizzes.create');
    Route::post('/quizzes', [QuizController::class, 'store'])->name('quizzes.store');

    Route::get('/quizzes/{quiz}/edit', [QuizController::class, 'edit'])
        ->can('update', 'quiz')->name('quizzes.edit');
    Route::put('/quizzes/{quiz}', [QuizController::class, 'update'])
        ->can('update', 'quiz')->name('quizzes.update');
    Route::delete('/quizzes/{quiz}', [QuizController::class, 'destroy'])
        ->can('delete', 'quiz')->name('quizzes.destroy');

    Route::post('/quizzes/{quiz}/publish', [QuizLifecycleController::class, 'publish'])
        ->can('publish', 'quiz')->name('quizzes.publish');
    Route::post('/quizzes/{quiz}/unpublish', [QuizLifecycleController::class, 'unpublish'])
        ->can('unpublish', 'quiz')->name('quizzes.unpublish');
    Route::post('/quizzes/{quiz}/duplicate', [QuizLifecycleController::class, 'duplicate'])
        ->can('duplicate', 'quiz')->name('quizzes.duplicate');
});
