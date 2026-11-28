<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Exceptions\QuizChanged;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishes a draft or republishes an unpublished quiz (PRD §5).
 *
 * The creator chooses Listed / Unlisted on every publish. `published_at` records the
 * first publish only. Publishing is refused unless the quiz passes publish validation.
 */
final class PublishQuiz
{
    public const MIN_QUESTIONS = 5;

    public const MAX_QUESTIONS = 15;

    /**
     * @throws ValidationException when the quiz is not ready to publish
     */
    public function handle(Quiz $quiz, bool $listed): Quiz
    {
        return DB::transaction(function () use ($quiz, $listed) {
            // Lock and re-read so the quiz can't change between validation and publish
            // (e.g. a draft save in another tab).
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);

            if ($quiz->status === QuizStatus::Published) {
                throw new QuizChanged('This quiz is already published.');
            }

            $errors = $this->problems($quiz);

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $quiz->forceFill([
                'status' => QuizStatus::Published,
                'is_listed' => $listed,
                'published_at' => $quiz->published_at ?? now(),
            ])->save();

            return $quiz;
        });
    }

    /**
     * PRD §5 publish validation, as messages keyed like the editor's fields.
     *
     * @return array<string, string>
     */
    public function problems(Quiz $quiz): array
    {
        $errors = [];

        if ($quiz->mode === null) {
            $errors['mode'] = 'Choose a mode.';
        }

        if ($quiz->seconds_per_question === null
            || $quiz->seconds_per_question < 2
            || $quiz->seconds_per_question > 10) {
            $errors['seconds_per_question'] = 'Choose a timer between 2 and 10 seconds.';
        }

        $questions = $quiz->questions()->get();
        $count = $questions->count();

        if ($count < self::MIN_QUESTIONS || $count > self::MAX_QUESTIONS) {
            $errors['questions'] = sprintf(
                'A quiz needs %d–%d questions (it has %d).',
                self::MIN_QUESTIONS,
                self::MAX_QUESTIONS,
                $count,
            );
        }

        foreach ($questions->values() as $i => $question) {
            $label = 'Question '.($i + 1);

            if (trim($question->prompt) === '') {
                $errors["questions.{$i}.prompt"] = "{$label}: enter a prompt.";
            }

            $options = array_map(fn (string $option) => trim($option), $question->options);

            if (count($options) !== 4 || in_array('', $options, true)) {
                $errors["questions.{$i}.options"] = "{$label}: fill in all 4 options.";
            } elseif (count(array_unique(array_map('mb_strtolower', $options))) !== 4) {
                $errors["questions.{$i}.options"] = "{$label}: the 4 options must all be different.";
            }

            $correct = $question->correct_option_index;
            if ($correct === null || $correct < 0 || $correct > 3) {
                $errors["questions.{$i}.correct_option_index"] = "{$label}: mark the correct option.";
            }
        }

        return $errors;
    }
}
