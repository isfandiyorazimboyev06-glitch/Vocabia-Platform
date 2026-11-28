<?php

namespace App\Modules\Progress\Http\Controllers;

use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Progress\Support\PlayHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET /plays: My plays (PRD §7). Every quiz the user has attempted, most recent first,
 * 20 per page with numbered pagination (Q8). Each entry: status (Passed ✓ / Attempted),
 * attempts, best result, first passed date and "Play again"; unpublished quizzes show as
 * "Unavailable" (PRD §5).
 */
final class PlaysController
{
    private const PER_PAGE = 20;

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        $plays = PlayHistory::query($user)
            ->paginate(self::PER_PAGE)
            ->through(fn (QuizUserStat $stat) => [
                'ulid' => $stat->quiz->ulid,
                'title' => $stat->quiz->title,
                'availability' => PlayHistory::availability($stat->quiz, $user),
                'passed' => $stat->passed,
                'attempts' => $stat->attempts,
                'best_reached' => $stat->best_reached,
                'question_count' => $stat->quiz->questions_count,
                'first_passed_at' => $stat->first_passed_at?->toIso8601String(),
            ]);

        // A page past the end (old link, fewer plays now): go to the last page.
        if ($plays->currentPage() > $plays->lastPage()) {
            return redirect()->route('plays', ['page' => $plays->lastPage()]);
        }

        return Inertia::render('progress/Plays', [
            'plays' => $plays->items(),
            'pagination' => [
                'current_page' => $plays->currentPage(),
                'last_page' => $plays->lastPage(),
                'total' => $plays->total(),
            ],
        ]);
    }
}
