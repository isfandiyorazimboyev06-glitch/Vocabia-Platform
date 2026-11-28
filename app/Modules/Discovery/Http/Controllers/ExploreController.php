<?php

namespace App\Modules\Discovery\Http\Controllers;

use App\Modules\Discovery\Support\ExploreQuery;
use App\Modules\Discovery\Support\QuizCard;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET /: Explore, the home page for everyone (PRD §7). Query string: sort (popular |
 * plays | newest), mode (strict | casual), q (search), page. Invalid values fall back to
 * the defaults. 24 per page, numbered pagination (Q8).
 */
final class ExploreController
{
    private const MAX_SEARCH_LENGTH = 100;

    public function __invoke(Request $request): Response|RedirectResponse
    {
        // Only plain strings count: `?mode[]=x` and the like fall back to the defaults.
        $text = fn (string $key): string => is_string($value = $request->query($key)) ? $value : '';

        $sort = in_array($text('sort'), ExploreQuery::SORTS, true) ? $text('sort') : 'popular';
        $mode = QuizMode::tryFrom($text('mode'));
        $search = mb_substr(trim($text('q')), 0, self::MAX_SEARCH_LENGTH);

        $quizzes = ExploreQuery::build($sort, $mode, $search)
            ->paginate((int) config('discovery.explore_per_page'))
            ->withQueryString();

        // A page past the end (e.g. an old link): go to the last page, same filters.
        if ($quizzes->currentPage() > $quizzes->lastPage()) {
            return redirect($quizzes->url($quizzes->lastPage()));
        }

        return Inertia::render('discovery/Explore', [
            'quizzes' => array_map(fn (Quiz $quiz) => QuizCard::from($quiz), $quizzes->items()),
            'pagination' => [
                'current_page' => $quizzes->currentPage(),
                'last_page' => $quizzes->lastPage(),
                'total' => $quizzes->total(),
            ],
            'filters' => ['sort' => $sort, 'mode' => $mode?->value, 'q' => $search],
        ]);
    }
}
