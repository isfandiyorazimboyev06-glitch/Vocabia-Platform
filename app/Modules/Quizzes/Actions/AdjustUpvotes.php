<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;

/**
 * Changes the cached quizzes.upvotes_count by +1 or −1 (PRD §4, §9). Called by the
 * Voting module inside the same transaction as the vote row.
 */
final class AdjustUpvotes
{
    public function handle(Quiz $quiz, int $delta): void
    {
        // Single atomic UPDATE; the counter doesn't change the quiz itself, so
        // updated_at keeps the row's current value.
        Quiz::query()->whereKey($quiz->id)->increment(
            'upvotes_count',
            $delta,
            ['updated_at' => DB::raw('updated_at')],
        );
    }
}
