<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Modules\Analytics\Support\QuizStats;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET /studio/quizzes/{quiz}/stats: creator analytics (PRD §7 Studio stats page). Creator
 * only (the Gate's `manage`, any status); available after unpublishing (PRD §5). Drafts
 * have only test runs, which never count (Q1), so they have no stats page (404).
 * Casual results are labelled "self-reported" (PRD §6, §7).
 */
final class QuizStatsController
{
    public function __invoke(Quiz $quiz): Response|RedirectResponse
    {
        abort_if($quiz->isDraft(), 404);

        $stats = new QuizStats($quiz);
        $players = $stats->players();

        // A players page past the end: go to the last one.
        if ($players->currentPage() > $players->lastPage()) {
            return redirect()->route('studio.quizzes.stats', ['quiz' => $quiz->id, 'players' => $players->lastPage()]);
        }

        return Inertia::render('analytics/QuizStats', [
            'quiz' => [
                'id' => $quiz->id,
                'ulid' => $quiz->ulid,
                'title' => $quiz->title,
                'status' => $quiz->status->value,
                'is_listed' => $quiz->is_listed,
                'mode' => $quiz->mode?->value,
                'self_reported' => $quiz->mode === QuizMode::Casual,
            ],
            'totals' => $stats->totals(),
            'questions' => $stats->questions(),
            'players' => array_map(fn (object $row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'avatar_url' => $row->avatar_url,
                'attempts' => (int) $row->attempts,
                'best' => (int) $row->best,
                'first_passed_at' => QuizStats::isoDate($row->first_passed_at),
            ], $players->items()),
            'players_pagination' => [
                'current_page' => $players->currentPage(),
                'last_page' => $players->lastPage(),
                'total' => $players->total(),
            ],
            'guests' => $stats->guests(),
        ]);
    }
}
