<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;

/**
 * Adds a finished, counted run to the quiz's public counters (PRD §4, §6 end-of-run
 * bookkeeping): runs_count, reached_sum, and passes_count on a pass.
 *
 * Callers (Gameplay) decide whether a run counts: never the creator's own runs (PRD §4,
 * Q2) and never draft test runs (Q1).
 */
final class RecordCountedRun
{
    public function handle(Quiz $quiz, int $reached, bool $passed): void
    {
        // Single atomic UPDATE (no read-modify-write race between concurrent runs).
        Quiz::query()->whereKey($quiz->id)->incrementEach(
            [
                'runs_count' => 1,
                'reached_sum' => $reached,
                'passes_count' => $passed ? 1 : 0,
            ],
            // Counters don't change the quiz itself: keep updated_at as it is in the row (not
            // the possibly stale value on the model).
            ['updated_at' => DB::raw('updated_at')],
        );
    }
}
