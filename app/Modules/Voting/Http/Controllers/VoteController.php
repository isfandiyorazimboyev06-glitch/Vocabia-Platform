<?php

namespace App\Modules\Voting\Http\Controllers;

use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Voting\Actions\ToggleVote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * POST /q/{quiz:ulid}/vote (PRD §9, §10). Signed-in users only (the `auth` middleware
 * sends guests to Google sign-in and back to the quiz page, PRD §3). A refusal comes back
 * as the `vote` validation error.
 */
final class VoteController
{
    public function __invoke(Request $request, Quiz $quiz, ToggleVote $toggle): RedirectResponse
    {
        $user = $request->user();

        // Drafts don't exist for anyone but their creator (PRD §10).
        abort_if($quiz->status === QuizStatus::Draft && ! $quiz->isCreatedBy($user), 404);

        $toggle->handle($quiz, $user);

        return back();
    }
}
