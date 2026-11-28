<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Quizzes\Exceptions\QuizChanged;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;

/**
 * "Duplicate as draft" (PRD §5): the way to change a published or unpublished quiz.
 * The copy is a new draft with the same content (same title, owner decision M2) and no
 * runs, analytics or votes.
 */
final class DuplicateQuiz
{
    public function handle(Quiz $quiz): Quiz
    {
        if ($quiz->isDraft()) {
            throw new QuizChanged('Drafts are edited directly, not duplicated.');
        }

        return DB::transaction(function () use ($quiz) {
            $copy = new Quiz($quiz->only(['title', 'description', 'mode', 'seconds_per_question']));
            $copy->user_id = $quiz->user_id;
            $copy->save();

            foreach ($quiz->questions()->get() as $question) {
                $copy->questions()->create(
                    $question->only(['position', 'prompt', 'options', 'correct_option_index']),
                );
            }

            return $copy;
        });
    }
}
