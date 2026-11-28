<?php

namespace App\Modules\Gameplay\Actions;

use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Exceptions\RunNotPlayable;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Gameplay\Support\RunPresenter;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Models\Question;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * POST /runs/{run}/answers (PRD §6 strict mode). The server's clock decides:
 * if received_at − current_issued_at > seconds_per_question + grace, the answer is a
 * timeout whatever was clicked. Writes a run_answers row; sudden death on anything but a
 * correct answer; the correct answer is never revealed.
 */
final class AnswerStrictQuestion
{
    /**
     * Retries on PostgreSQL deadlocks / serialization failures: starts, answers and
     * bookkeeping lock runs and quizzes, and a player can hit two of them at once
     * (e.g. two tabs).
     */
    private const TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private readonly FinishRun $finishRun,
        private readonly CloseUnavailableRun $closeUnavailable,
    ) {}

    /**
     * @param  int  $number  the question number (1-based) the client is answering
     * @param  int|null  $displayedIndex  the option position the player clicked (0–3)
     * @param  FailureReason|null  $reason  timeout / focus_lost reported by the client
     * @return array<string, mixed>
     */
    public function handle(QuizRun $run, int $number, ?int $displayedIndex, ?FailureReason $reason, CarbonInterface $receivedAt): array
    {
        return DB::transaction(function () use ($run, $number, $displayedIndex, $reason, $receivedAt) {
            $run = QuizRun::query()->with('quiz')->lockForUpdate()->findOrFail($run->id);

            if ($run->mode !== QuizMode::Strict) {
                throw RunNotPlayable::wrongMode();
            }

            if (! $run->isInProgress()) {
                throw RunNotPlayable::finished();
            }

            // Unpublished: the run closes on this request whatever it carries (PRD §5).
            if ($closed = $this->closeUnavailable->handle($run, $receivedAt)) {
                return $closed;
            }

            // Owner decision M3a #4: a retried or double-sent answer names a question the
            // run has moved past. Rejected before anything is written.
            if ($number !== $run->current_index + 1) {
                throw RunNotPlayable::staleQuestion();
            }

            $quiz = $run->quiz;
            $question = Question::query()->findOrFail($run->question_order[$run->current_index]);
            $limitMs = (int) $quiz->seconds_per_question * 1000;
            $elapsedMs = (int) max(0, floor($run->current_issued_at?->diffInMilliseconds($receivedAt) ?? 0));
            $lateBeyondGrace = $elapsedMs > $limitMs + (int) config('gameplay.grace_ms');

            $chosen = null;
            $failure = null;

            if ($lateBeyondGrace || $reason === FailureReason::Timeout) {
                $failure = FailureReason::Timeout;
            } elseif ($reason === FailureReason::FocusLost) {
                $failure = FailureReason::FocusLost;
            } else {
                $chosen = $run->option_orders[$question->id][(int) $displayedIndex] ?? null;
                $failure = $chosen === $question->correct_option_index ? null : FailureReason::WrongAnswer;
            }

            $run->answers()->create([
                'question_id' => $question->id,
                'chosen_option_index' => $chosen,
                'is_correct' => $failure === null,
                'failure_reason' => $failure,
                // Q4: a timeout records the configured limit; otherwise server-measured.
                'time_ms' => $failure === FailureReason::Timeout ? $limitMs : $elapsedMs,
            ]);

            if ($failure !== null) {
                $stat = $this->finishRun->handle($run, RunStatus::Failed, $failure, $receivedAt);

                return ['verdict' => $failure->value, 'result' => RunPresenter::result($run, $stat)];
            }

            $run->reached += 1;

            if ($run->current_index + 1 >= $run->questionCount()) {
                $stat = $this->finishRun->handle($run, RunStatus::Passed, null, $receivedAt);

                return ['verdict' => 'correct', 'result' => RunPresenter::result($run, $stat)];
            }

            $run->current_index += 1;
            // The next question's clock starts now, as it is issued: time spent waiting
            // for the lock or processing this answer isn't charged to the player.
            $run->current_issued_at = now();
            $run->save();

            $next = Question::query()->findOrFail($run->question_order[$run->current_index]);

            return ['verdict' => 'correct', 'question' => RunPresenter::strictQuestion($run, $next)];
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }
}
