<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Exceptions\QuizChanged;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;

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
        // Lock and re-read: it may have been unpublished in another tab meanwhile.
        return DB::transaction(function () use ($quiz) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);

            if ($quiz->status !== QuizStatus::Published) {
                throw new QuizChanged('This quiz is not published any more.');
            }

            $quiz->forceFill(['status' => QuizStatus::Unpublished])->save();

            return $quiz;
        });
    }
}
