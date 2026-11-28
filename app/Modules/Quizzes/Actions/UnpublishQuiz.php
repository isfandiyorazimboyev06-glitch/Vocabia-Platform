<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use LogicException;

/**
 * Unpublishes a published quiz (PRD §5). It can be published again later.
 *
 * The other unpublishing effects (closing in-progress runs, "no longer available" and
 * "Unavailable" in history) belong to Gameplay, Discovery and Progress.
 */
final class UnpublishQuiz
{
    public function handle(Quiz $quiz): Quiz
    {
        if ($quiz->status !== QuizStatus::Published) {
            throw new LogicException('Only a published quiz can be unpublished.');
        }

        $quiz->forceFill(['status' => QuizStatus::Unpublished])->save();

        return $quiz;
    }
}
