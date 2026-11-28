<?php

namespace App\Modules\Discovery\Support;

use App\Modules\Identity\Models\User;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PRD §8 suggestions: one mixed list of up to 12 quizzes on the quiz page.
 *
 * Candidates: published, listed quizzes other than the current one that the viewer has
 * not passed (signed-in users; guests have no personal stats, owner decision M5 #3).
 *
 *   score = w_author × (same creator ? 1 : 0)
 *         + w_stats  × (1 − |pass_rate_a − pass_rate_b|)   (0.5 if either < 10 runs)
 *         + w_votes  × log10(1 + upvotes_count)
 *
 * At most 3 per creator. One SQL query over the cached counters (no jobs); ABS, LOG10 and
 * ROW_NUMBER() work on PostgreSQL and on SQLite builds with math functions
 * (SQLITE_ENABLE_MATH_FUNCTIONS, the default since 3.35; the app image has SQLite 3.46
 * with them). The SQLite tests run LOG10, so a build without them fails loudly; PRD §2's
 * fallback would then be computing that term in PHP.
 */
final class Suggestions
{
    /**
     * @return Collection<int, Quiz> with a `score` attribute, best first
     */
    public static function for(Quiz $current, ?User $viewer): Collection
    {
        $config = config('discovery.suggestions');
        // At least 1, so pass rates never divide by zero.
        $minRuns = max(1, (int) config('discovery.min_counted_runs'));
        $weights = $config['weights'];
        $currentRate = $current->runs_count >= $minRuns
            ? $current->passes_count / $current->runs_count
            : null;

        // Numbers are bound as DOUBLE PRECISION so PostgreSQL doesn't guess their type.
        $number = 'CAST(? AS DOUBLE PRECISION)';
        $statsTerm = $currentRate === null
            ? $number
            : "CASE WHEN runs_count < ? THEN {$number} ELSE 1 - ABS(passes_count * 1.0 / runs_count - {$number}) END";
        $statsBindings = $currentRate === null
            ? [$config['neutral_stats']]
            : [$minRuns, $config['neutral_stats'], $currentRate];

        $score = "{$number} * (CASE WHEN user_id = ? THEN 1 ELSE 0 END)"
            ." + {$number} * ({$statsTerm})"
            ." + {$number} * LOG10(1.0 + upvotes_count)";
        $bindings = [$weights['author'], $current->user_id, $weights['stats'], ...$statsBindings, $weights['votes']];

        $candidates = Quiz::query()
            ->select('quizzes.*')
            ->selectRaw("{$score} AS score", $bindings)
            ->where('status', QuizStatus::Published)
            ->where('is_listed', true)
            ->whereKeyNot($current->id)
            ->when($viewer !== null, fn ($query) => $query->whereNotExists(
                QuizUserStat::query()
                    ->select(DB::raw(1))
                    ->whereColumn('quiz_user_stats.quiz_id', 'quizzes.id')
                    ->where('quiz_user_stats.user_id', $viewer?->id)
                    ->where('quiz_user_stats.passed', true)
                    ->toBase(),
            ));

        $ranked = DB::query()
            ->fromSub($candidates, 'candidates')
            ->select('candidates.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY score DESC, id DESC) AS creator_rank');

        return Quiz::query()
            ->fromSub($ranked, 'quizzes')
            ->select('quizzes.*')
            ->where('creator_rank', '<=', $config['per_creator'])
            ->orderByDesc('score')
            ->orderByDesc('id')
            ->limit($config['limit'])
            ->with('creator:id,name,avatar_url')
            ->withCount('questions')
            ->get();
    }
}
