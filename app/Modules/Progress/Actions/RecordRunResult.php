<?php

namespace App\Modules\Progress\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Models\Quiz;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Updates a signed-in user's record for a quiz after a finished run (PRD §6 end-of-run
 * bookkeeping): attempts++, best_reached = max, passed, first_passed_at, last_played_at.
 *
 * Includes the creator's own runs on their published quizzes (Q2). Gameplay doesn't call
 * this for draft test runs (owner decision M3). Call inside the run's transaction.
 */
final class RecordRunResult
{
    public function handle(User $user, Quiz $quiz, int $reached, bool $passed, CarbonInterface $finishedAt): QuizUserStat
    {
        $stat = $this->lockedRow($user, $quiz);

        $stat->attempts += 1;
        $stat->best_reached = max($stat->best_reached, $reached);
        $stat->last_played_at = $finishedAt;

        if ($passed && ! $stat->passed) {
            $stat->passed = true;
            $stat->first_passed_at = $finishedAt;
        }

        $stat->save();

        return $stat;
    }

    private function lockedRow(User $user, Quiz $quiz): QuizUserStat
    {
        $find = fn () => QuizUserStat::query()
            ->where(['user_id' => $user->id, 'quiz_id' => $quiz->id])
            ->lockForUpdate()
            ->first();

        $stat = $find();

        if ($stat !== null) {
            return $stat;
        }

        try {
            // Nested transaction = savepoint: on PostgreSQL a failed INSERT would
            // otherwise abort the caller's whole transaction.
            return DB::transaction(function () use ($user, $quiz) {
                $stat = new QuizUserStat;
                $stat->forceFill([
                    'user_id' => $user->id,
                    'quiz_id' => $quiz->id,
                    'attempts' => 0,
                    'best_reached' => 0,
                    'passed' => false,
                    'last_played_at' => now(),
                ])->save();

                return $stat;
            });
        } catch (UniqueConstraintViolationException) {
            // Another finished run created the row first.
            return $find() ?? throw new LogicException('quiz_user_stats row vanished.');
        }
    }
}
