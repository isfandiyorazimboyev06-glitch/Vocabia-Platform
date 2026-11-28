<?php

use App\Modules\Analytics\Http\Controllers\QuizStatsController;
use Illuminate\Support\Facades\Route;

// Analytics module routes (loaded with the `web` middleware group by AnalyticsServiceProvider).
// PRD §10: GET /studio/quizzes/{quiz}/stats, creator only. Studio routes use the numeric
// id (creator-only, never shared).

Route::get('/studio/quizzes/{quiz}/stats', QuizStatsController::class)
    ->middleware('auth')
    ->can('manage', 'quiz')
    ->where('quiz', '[0-9]{1,18}')
    ->name('studio.quizzes.stats');
