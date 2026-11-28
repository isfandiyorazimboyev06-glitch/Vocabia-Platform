<?php

namespace App\Modules\Gameplay\Actions;

use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Quizzes\Models\Quiz;

/**
 * Q5: deletes a draft's test runs (Q1) after a gameplay-affecting change: questions,
 * options, correct answers, timer or mode. Title and description changes don't trigger
 * it. Wired to the Quiz / Question model events in GameplayServiceProvider.
 */
final class DeleteTestRuns
{
    public function handle(Quiz|int $quiz): void
    {
        QuizRun::query()
            ->where('quiz_id', $quiz instanceof Quiz ? $quiz->id : $quiz)
            ->where('is_test_run', true)
            ->delete();
    }
}
