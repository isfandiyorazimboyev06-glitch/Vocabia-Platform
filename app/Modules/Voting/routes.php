<?php

use App\Modules\Voting\Http\Controllers\VoteController;
use Illuminate\Support\Facades\Route;

// Voting module routes (loaded with the `web` middleware group by VotingServiceProvider).
// PRD §10: POST /q/{quiz:ulid}/vote toggles the upvote (auth). Public URL, so by ULID.

Route::post('/q/{quiz:ulid}/vote', VoteController::class)
    ->middleware(['auth', 'throttle:votes'])
    ->name('quizzes.vote');
