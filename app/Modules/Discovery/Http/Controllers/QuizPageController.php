<?php

namespace App\Modules\Discovery\Http\Controllers;

use App\Modules\Discovery\Support\QuizCard;
use App\Modules\Discovery\Support\Suggestions;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Voting\Actions\VoteRules;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET /q/{quiz:ulid}: the quiz page, also the share link for unlisted quizzes (PRD §7).
 * Published quizzes are visible to everyone. Drafts exist only for their creator
 * (PRD §10: 404 for anyone else). Unpublished quizzes show their creator the page and
 * everyone else "This quiz is no longer available" (PRD §5 unpublishing effects), with
 * no quiz details. The creator check is the Gate's `manage` ability. The play screen
 * runs on this page and talks to the Gameplay endpoints; no question or answer data is
 * sent here.
 */
final class QuizPageController
{
    public function __invoke(Request $request, Quiz $quiz, VoteRules $voteRules): Response
    {
        $user = $request->user();

        $isCreator = $user?->can('manage', $quiz) ?? false;

        abort_if($quiz->status === QuizStatus::Draft && ! $isCreator, 404);

        if ($quiz->status === QuizStatus::Unpublished && ! $isCreator) {
            return Inertia::render('discovery/QuizUnavailable');
        }

        $quiz->load('creator')->loadCount('questions');

        return Inertia::render('discovery/QuizPage', [
            'quiz' => [
                'ulid' => $quiz->ulid,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'mode' => $quiz->mode?->value,
                'status' => $quiz->status->value,
                'seconds_per_question' => $quiz->seconds_per_question,
                'question_count' => $quiz->questions_count,
                'plays' => $quiz->runs_count,
                'upvotes' => $quiz->upvotes_count,
                'creator' => [
                    'name' => $quiz->creator->name,
                    'avatar_url' => $quiz->creator->avatar_url,
                ],
            ],
            'is_creator' => $isCreator,
            // PRD §9, Q7: the upvote button's state and why voting may be unavailable.
            'vote' => $voteRules->state($quiz, $user),
            'general_stats' => $this->generalStats($quiz),
            'your_stats' => $user === null ? null : $this->yourStats($quiz, $user->id),
            // PRD §8: up to 12 suggestions. Lazy, so the play screen's partial reloads
            // after a run don't recompute them.
            'suggestions' => fn () => Suggestions::for($quiz, $user)
                ->map(fn (Quiz $suggestion) => QuizCard::from($suggestion))
                ->values()
                ->all(),
        ]);
    }

    /**
     * PRD §7 general stats: pass rate and average questions reached over counted runs
     * (the counters already exclude the creator's runs and test runs). Null below the
     * threshold, shown as "Not enough plays yet".
     *
     * @return array{pass_rate: float, average_reached: float}|null
     */
    private function generalStats(Quiz $quiz): ?array
    {
        if ($quiz->runs_count < max(1, (int) config('discovery.min_counted_runs'))) {
            return null;
        }

        return [
            'pass_rate' => $quiz->passes_count / $quiz->runs_count,
            'average_reached' => $quiz->reached_sum / $quiz->runs_count,
        ];
    }

    /**
     * PRD §7 "Your stats (signed-in)": attempts, best result, passed. Null if the user
     * hasn't played this quiz yet.
     *
     * @return array{attempts: int, best_reached: int, passed: bool}|null
     */
    private function yourStats(Quiz $quiz, int $userId): ?array
    {
        $stat = QuizUserStat::query()->where('quiz_id', $quiz->id)->where('user_id', $userId)->first();

        return $stat === null ? null : [
            'attempts' => $stat->attempts,
            'best_reached' => $stat->best_reached,
            'passed' => $stat->passed,
        ];
    }
}
