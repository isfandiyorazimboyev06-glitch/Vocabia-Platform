<?php

namespace App\Modules\Gameplay\Actions;

use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Gameplay\Support\PlayAccess;
use App\Modules\Progress\Actions\RecordRunResult;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Actions\RecordCountedRun;
use Carbon\CarbonInterface;
use LogicException;

/**
 * End-of-run bookkeeping (PRD §6), inside the caller's transaction:
 *  1. the run's status, failure_reason, reached and finished_at
 *  2. the quiz's public counters, unless the runner is the creator (Q2) or it's a draft
 *     test run (Q1)
 *  3. the signed-in runner's quiz_user_stats, including the creator's own runs (Q2) but
 *     never draft test runs (owner decision M3)
 *
 * Returns the runner's updated stats (for "Attempt #N · Best"), or null.
 */
final class FinishRun
{
    public function __construct(
        private readonly RecordCountedRun $recordCountedRun,
        private readonly RecordRunResult $recordRunResult,
    ) {}

    public function handle(QuizRun $run, RunStatus $status, ?FailureReason $reason, CarbonInterface $finishedAt): ?QuizUserStat
    {
        if (! in_array($status, [RunStatus::Passed, RunStatus::Failed], true)) {
            throw new LogicException('Only passed or failed runs are finished; abandoned runs are not counted.');
        }

        $run->forceFill([
            'status' => $status,
            'failure_reason' => $reason,
            'finished_at' => $finishedAt,
        ])->save();

        if ($run->is_test_run) {
            return null;
        }

        $quiz = $run->quiz;
        $user = $run->user;
        $passed = $status === RunStatus::Passed;

        $stat = $user === null
            ? null
            : $this->recordRunResult->handle($user, $quiz, $run->reached, $passed, $finishedAt);

        // Last, so the quiz row (shared by every player of this quiz) is locked by the
        // counter UPDATE only for the end of the transaction.
        if (! PlayAccess::isCreator($quiz, $user)) {
            $this->recordCountedRun->handle($quiz, $run->reached, $passed);
        }

        return $stat;
    }
}
