<?php

namespace App\Modules\Gameplay\Support;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;

/**
 * Who may play a quiz (PRD §5 lifecycle table, §10): published quizzes, listed or
 * unlisted, by everyone including guests; drafts (test play) and unpublished quizzes by
 * their creator only. Uses the public Quiz::isCreatedBy(), not the Quizzes policy.
 */
final class PlayAccess
{
    public static function canPlay(Quiz $quiz, ?User $user): bool
    {
        if ($quiz->status === QuizStatus::Published) {
            return true;
        }

        return $quiz->isCreatedBy($user);
    }

    public static function isCreator(Quiz $quiz, ?User $user): bool
    {
        return $quiz->isCreatedBy($user);
    }
}
