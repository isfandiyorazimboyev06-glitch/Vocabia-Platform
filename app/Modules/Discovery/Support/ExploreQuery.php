<?php

namespace App\Modules\Discovery\Support;

use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Database\Eloquent\Builder;

/**
 * Explore (PRD §7): published, listed quizzes; sort Popular (default) / Most played /
 * Newest; search in title and description; mode filter. Portable SQL only (PRD §2):
 * case-insensitive search uses LOWER() … LIKE on both databases.
 */
final class ExploreQuery
{
    public const SORTS = ['popular', 'plays', 'newest'];

    /**
     * @return Builder<Quiz>
     */
    public static function build(string $sort, ?QuizMode $mode, string $search): Builder
    {
        $query = Quiz::query()
            ->where('status', QuizStatus::Published)
            ->where('is_listed', true)
            ->when($mode !== null, fn (Builder $q) => $q->where('mode', $mode))
            ->when($search !== '', function (Builder $q) use ($search) {
                // The search text is literal: escape LIKE's wildcards.
                $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search)).'%';
                $q->where(fn (Builder $inner) => $inner
                    ->whereRaw("LOWER(title) LIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ? ESCAPE '\\'", [$pattern]));
            })
            ->with('creator:id,name,avatar_url')
            ->withCount('questions');

        $column = match ($sort) {
            'plays' => 'runs_count',
            'newest' => 'published_at',
            default => 'upvotes_count',
        };

        // A stable order (ties by newest id), so pages don't shift between requests.
        return $query->orderByDesc($column)->orderByDesc('id');
    }
}
