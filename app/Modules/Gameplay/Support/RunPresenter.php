<?php

namespace App\Modules\Gameplay\Support;

use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Models\Question;

/**
 * Builds the JSON the play screen receives. The single place deciding what leaves the
 * server: strict payloads never contain answer data or questions ahead of time
 * (PRD §6), and results never reveal the correct answer.
 */
final class RunPresenter
{
    /**
     * Strict: only the current question, options in this run's display order.
     *
     * @return array{number: int, total: int, prompt: string, options: list<string>}
     */
    public static function strictQuestion(QuizRun $run, Question $question): array
    {
        $order = $run->option_orders[$question->id] ?? [0, 1, 2, 3];

        return [
            'number' => $run->current_index + 1,
            'total' => $run->questionCount(),
            'prompt' => $question->prompt,
            'options' => array_map(fn (int $original) => $question->options[$original], $order),
        ];
    }

    /**
     * Casual: every question with options in original order, plus
     * answer_hash = sha256(salt + ":" + question_id + ":" + correct_option_text) (PRD §6).
     *
     * @param  iterable<Question>  $questions
     * @return list<array{id: int, prompt: string, options: list<string>, answer_hash: string}>
     */
    public static function casualQuestions(QuizRun $run, iterable $questions): array
    {
        $payload = [];

        foreach ($questions as $question) {
            $correct = $question->options[(int) $question->correct_option_index];

            $payload[] = [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'options' => $question->options,
                'answer_hash' => hash('sha256', $run->salt.':'.$question->id.':'.$correct),
            ];
        }

        return $payload;
    }

    /**
     * The outcome of a finished (or closed) run, without the correct answer.
     * attempt / best only for signed-in users with personal stats (PRD §6 result screens).
     *
     * @return array{status: string, failure_reason: string|null, reached: int, total: int, attempt: int|null, best: int|null}
     */
    public static function result(QuizRun $run, ?QuizUserStat $stat): array
    {
        return [
            'status' => $run->status->value,
            'failure_reason' => $run->failure_reason?->value,
            'reached' => $run->reached,
            'total' => $run->questionCount(),
            'attempt' => $stat?->attempts,
            'best' => $stat?->best_reached,
        ];
    }
}
