<?php

namespace App\Modules\Gameplay\Actions;

use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Quizzes\Enums\QuizMode;
use Carbon\CarbonInterface;

/**
 * Closes an in-progress run that won't be continued (Q3, used consistently):
 *  - when the same player starts a new run on the same quiz (PRD §6 start step 2)
 *  - when the quiz was unpublished, on the player's next request (PRD §5)
 *
 * A strict run whose current question's deadline has passed is finalized as
 * failed/timeout (with a timeout answer row, Q4, and normal bookkeeping); anything else
 * becomes `abandoned` (not counted). Call inside a transaction with the run locked.
 */
final class RunAbandoner
{
    public function __construct(private readonly FinishRun $finishRun) {}

    public function handle(QuizRun $run, CarbonInterface $now): void
    {
        if (! $run->isInProgress()) {
            return;
        }

        if ($run->mode === QuizMode::Strict && $this->deadlinePassed($run, $now)) {
            $limitMs = $this->limitMs($run);

            $run->answers()->create([
                'question_id' => $run->question_order[$run->current_index],
                'chosen_option_index' => null,
                'is_correct' => false,
                'failure_reason' => FailureReason::Timeout,
                'time_ms' => $limitMs, // Q4
            ]);

            $this->finishRun->handle($run, RunStatus::Failed, FailureReason::Timeout, $now);

            return;
        }

        $run->forceFill(['status' => RunStatus::Abandoned, 'finished_at' => $now])->save();
    }

    public static function deadline(QuizRun $run): ?CarbonInterface
    {
        $issued = $run->current_issued_at;
        $seconds = $run->quiz->seconds_per_question;

        if ($issued === null || $seconds === null) {
            return null;
        }

        return $issued->copy()->addMilliseconds($seconds * 1000 + (int) config('gameplay.grace_ms'));
    }

    private function deadlinePassed(QuizRun $run, CarbonInterface $now): bool
    {
        $deadline = self::deadline($run);

        return $deadline !== null && $now->greaterThan($deadline);
    }

    private function limitMs(QuizRun $run): int
    {
        return (int) $run->quiz->seconds_per_question * 1000;
    }
}
