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
use Illuminate\Validation\ValidationException;

/**
 * POST /runs/{run}/submit (PRD §6 casual mode). The server re-checks correctness against
 * the real answers and derives pass/fail itself; it trusts reported timings and the
 * timeout / focus_lost reasons. Casual has no grace: a reported time over
 * seconds_per_question × 1000 is a timeout (Q4, owner decision M3).
 *
 * The log is in play order and ends at the first failure (sudden death); a pass needs
 * every question answered correctly.
 */
final class SubmitCasualRun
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
     * @param  array<int, array{question_id: int, chosen_option_index: int|null, reason?: string|null, time_ms: int}>  $log
     * @return array<string, mixed>
     *
     * @throws ValidationException when the log is inconsistent with the run
     */
    public function handle(QuizRun $run, array $log, CarbonInterface $receivedAt): array
    {
        return DB::transaction(function () use ($run, $log, $receivedAt) {
            $run = QuizRun::query()->with('quiz')->lockForUpdate()->findOrFail($run->id);

            if ($run->mode !== QuizMode::Casual) {
                throw RunNotPlayable::wrongMode();
            }

            if (! $run->isInProgress()) {
                throw RunNotPlayable::finished();
            }

            if ($closed = $this->closeUnavailable->handle($run, $receivedAt)) {
                return $closed;
            }

            $limitMs = (int) $run->quiz->seconds_per_question * 1000;
            $questions = Question::query()->whereIn('id', $run->question_order)->get()->keyBy('id');
            $failure = null;

            foreach (array_values($log) as $i => $entry) {
                if ($failure !== null) {
                    throw ValidationException::withMessages(['answers' => 'The run already ended at an earlier answer.']);
                }

                $question = $questions->get((int) $entry['question_id'])
                    ?? throw ValidationException::withMessages(["answers.{$i}.question_id" => 'This question is not part of the run.']);

                $reported = FailureReason::tryFrom((string) ($entry['reason'] ?? ''));
                $chosen = isset($entry['chosen_option_index']) ? (int) $entry['chosen_option_index'] : null;
                $timeMs = (int) $entry['time_ms'];

                if ($reported !== null) {
                    $failure = $reported;
                    $chosen = null;
                } elseif ($timeMs > $limitMs) {
                    $failure = FailureReason::Timeout;
                } elseif ($chosen === null) {
                    throw ValidationException::withMessages(["answers.{$i}.chosen_option_index" => 'An answer needs an option or a reason.']);
                } elseif ($chosen !== $question->correct_option_index) {
                    $failure = FailureReason::WrongAnswer;
                }

                $run->answers()->create([
                    'question_id' => $question->id,
                    'chosen_option_index' => $chosen,
                    'is_correct' => $failure === null,
                    'failure_reason' => $failure,
                    'time_ms' => $timeMs,
                ]);

                if ($failure === null) {
                    $run->reached += 1;
                }
            }

            if ($failure === null && $run->reached !== $run->questionCount()) {
                throw ValidationException::withMessages(['answers' => 'Every question must be answered.']);
            }

            $stat = $this->finishRun->handle(
                $run,
                $failure === null ? RunStatus::Passed : RunStatus::Failed,
                $failure,
                $receivedAt,
            );

            return ['result' => RunPresenter::result($run, $stat)];
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }
}
