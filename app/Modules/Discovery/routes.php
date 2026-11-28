<?php

use App\Modules\Discovery\Http\Controllers\ExploreController;
use App\Modules\Discovery\Http\Controllers\QuizPageController;
use Illuminate\Support\Facades\Route;

// Discovery module routes (loaded with the `web` middleware group by DiscoveryServiceProvider).
// PRD §10: GET / (Explore) and GET /q/{quiz:ulid} (quiz page; public, so bound by ULID).

Route::get('/', ExploreController::class)->name('home');
Route::get('/q/{quiz:ulid}', QuizPageController::class)->name('quizzes.show');
