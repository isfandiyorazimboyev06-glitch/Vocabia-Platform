<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Quizzes\Exceptions\QuizChanged;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;

/**
 * Hard-deletes a draft (PRD §5). Its questions (and, from M3, the creator's test runs)
 * go with it through `cascade on delete`. Published and unpublished quizzes can never
 * be deleted.
 */
final class DeleteDraft
{
    public function handle(Quiz $quiz): void
    {
        // Lock and re-read: a publish from another tab may have committed since the
        // route loaded the quiz.
        DB::transaction(function () use ($quiz) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);

            if (! $quiz->isDraft()) {
                throw new QuizChanged('This quiz was published in another tab, so it can no longer be deleted.');
            }

            $quiz->delete();
        });
    }
}
