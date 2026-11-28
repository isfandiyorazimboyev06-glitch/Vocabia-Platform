<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Gameplay\Models\RunAnswer;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * Creator analytics for one quiz (PRD §7 Studio stats page), read from quiz_runs and
 * run_answers. Counted runs only: finished (passed or failed; abandoned runs don't
 * count, owner decision M6 #4), never draft test runs (Q1), never the creator's own
 * runs (Q2). Portable SQL (PRD §2).
 */
final class QuizStats
{
    public const PLAYERS_PER_PAGE = 20;

    public function __construct(private readonly Quiz $quiz) {}

    /**
     * @return Builder<QuizRun>
     */
    public function countedRuns(): Builder
    {
        return QuizRun::query()
            ->where('quiz_runs.quiz_id', $this->quiz->id)
            ->where('quiz_runs.is_test_run', false)
            ->whereIn('quiz_runs.status', [RunStatus::Passed, RunStatus::Failed])
            ->where(fn (Builder $query) => $query
                ->whereNull('quiz_runs.user_id')
                ->orWhere('quiz_runs.user_id', '!=', $this->quiz->user_id));
    }

    /**
     * Totals: runs, unique players (signed-in users + distinct guest tokens), pass rate.
     *
     * @return array{runs: int, unique_players: int, pass_rate: float|null}
     */
    public function totals(): array
    {
        $row = $this->countedRuns()
            ->toBase()
            ->selectRaw('COUNT(*) AS runs')
            ->selectRaw('COUNT(DISTINCT quiz_runs.user_id) AS users')
            ->selectRaw('COUNT(DISTINCT quiz_runs.guest_token) AS guests')
            ->selectRaw('SUM(CASE WHEN quiz_runs.status = ? THEN 1 ELSE 0 END) AS passes', [RunStatus::Passed->value])
            ->first();

        $runs = (int) ($row->runs ?? 0);

        return [
            'runs' => $runs,
            'unique_players' => (int) ($row->users ?? 0) + (int) ($row->guests ?? 0),
            'pass_rate' => $runs > 0 ? (float) $row->passes / $runs : null,
        ];
    }

    /**
     * Per question, in authoring order: correct rate, most-picked wrong option, average
     * answer time (only answers that picked an option, owner decision M6 #5), and the
     * timeout / wrong / focus-lost split.
     *
     * @return list<array<string, mixed>>
     */
    public function questions(): array
    {
        $counted = $this->countedRuns()->select('quiz_runs.id');

        $rows = RunAnswer::query()
            ->toBase()
            ->whereIn('quiz_run_id', $counted)
            ->groupBy('question_id')
            ->select('question_id')
            ->selectRaw('COUNT(*) AS answers')
            ->selectRaw('SUM(CASE WHEN failure_reason IS NULL THEN 1 ELSE 0 END) AS correct')
            // Owner decision M6 #5: only real answers (correct or wrong). A casual answer
            // past the limit is a timeout even though it names an option.
            ->selectRaw('AVG(CASE WHEN chosen_option_index IS NOT NULL AND (failure_reason IS NULL OR failure_reason = ?) THEN time_ms END) AS average_ms', [FailureReason::WrongAnswer->value])
            ->selectRaw('SUM(CASE WHEN failure_reason = ? THEN 1 ELSE 0 END) AS timeouts', [FailureReason::Timeout->value])
            ->selectRaw('SUM(CASE WHEN failure_reason = ? THEN 1 ELSE 0 END) AS wrong', [FailureReason::WrongAnswer->value])
            ->selectRaw('SUM(CASE WHEN failure_reason = ? THEN 1 ELSE 0 END) AS focus_lost', [FailureReason::FocusLost->value])
            ->get()
            ->keyBy('question_id');

        // Most-picked wrong option per question (ties: the lower option index).
        $wrongPicks = RunAnswer::query()
            ->toBase()
            ->whereIn('quiz_run_id', $counted)
            ->where('failure_reason', FailureReason::WrongAnswer->value)
            ->whereNotNull('chosen_option_index')
            ->groupBy('question_id', 'chosen_option_index')
            ->select('question_id', 'chosen_option_index')
            ->selectRaw('COUNT(*) AS picks')
            ->orderByDesc('picks')
            ->orderBy('chosen_option_index')
            ->get()
            ->groupBy('question_id')
            ->map(fn ($picks) => $picks->first());

        return $this->quiz->questions()->get()
            ->map(function (Question $question) use ($rows, $wrongPicks) {
                $row = $rows->get($question->id);
                $answers = (int) ($row->answers ?? 0);
                $wrong = $wrongPicks->get($question->id);

                return [
                    'id' => $question->id,
                    'prompt' => $question->prompt,
                    'answers' => $answers,
                    'correct_rate' => $answers > 0 ? (float) $row->correct / $answers : null,
                    'most_picked_wrong' => $wrong === null ? null : [
                        'text' => $question->options[(int) $wrong->chosen_option_index],
                        'picks' => (int) $wrong->picks,
                    ],
                    'average_ms' => $row?->average_ms === null ? null : (int) round((float) $row->average_ms),
                    'failures' => [
                        'timeout' => (int) ($row->timeouts ?? 0),
                        'wrong_answer' => (int) ($row->wrong ?? 0),
                        'focus_lost' => (int) ($row->focus_lost ?? 0),
                    ],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Signed-in players: name, attempts, best result, first pass date. Best first, then
     * most attempts; 20 per page (owner decision M6 #6). Never an email.
     */
    public function players(): LengthAwarePaginator
    {
        $passed = RunStatus::Passed->value;

        return $this->countedRuns()
            ->toBase()
            ->join('users', 'users.id', '=', 'quiz_runs.user_id')
            ->groupBy('users.id', 'users.name', 'users.avatar_url')
            ->select('users.id', 'users.name', 'users.avatar_url')
            ->selectRaw('COUNT(*) AS attempts')
            ->selectRaw('MAX(quiz_runs.reached) AS best')
            ->selectRaw('MIN(CASE WHEN quiz_runs.status = ? THEN quiz_runs.finished_at END) AS first_passed_at', [$passed])
            ->orderByDesc('best')
            ->orderByDesc('attempts')
            ->orderBy('users.id')
            ->paginate(self::PLAYERS_PER_PAGE, pageName: 'players');
    }

    /**
     * All guests as one "Guests" row (PRD §7), or null if no guest has played.
     *
     * @return array{attempts: int, best: int, first_passed_at: string|null}|null
     */
    public function guests(): ?array
    {
        $row = $this->countedRuns()
            ->toBase()
            ->whereNull('quiz_runs.user_id')
            ->selectRaw('COUNT(*) AS attempts')
            ->selectRaw('MAX(quiz_runs.reached) AS best')
            ->selectRaw('MIN(CASE WHEN quiz_runs.status = ? THEN quiz_runs.finished_at END) AS first_passed_at', [RunStatus::Passed->value])
            ->first();

        if ($row === null || (int) $row->attempts === 0) {
            return null;
        }

        return [
            'attempts' => (int) $row->attempts,
            'best' => (int) $row->best,
            'first_passed_at' => self::isoDate($row->first_passed_at),
        ];
    }

    /** A database timestamp (string from an aggregate) as ISO 8601. */
    public static function isoDate(mixed $value): ?string
    {
        return $value === null ? null : Date::parse((string) $value)->toIso8601String();
    }
}
