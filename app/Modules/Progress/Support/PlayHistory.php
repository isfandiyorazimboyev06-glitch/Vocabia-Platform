<?php

namespace App\Modules\Progress\Support;

use App\Modules\Identity\Models\User;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Database\Eloquent\Builder;

/**
 * A signed-in user's play history (PRD §7 My plays and sidebar), read from
 * quiz_user_stats, most recently played first. Draft test runs never write stats (Q1).
 */
final class PlayHistory
{
    /**
     * @return Builder<QuizUserStat>
     */
    public static function query(User $user): Builder
    {
        return QuizUserStat::query()
            ->where('user_id', $user->id)
            ->with(['quiz' => fn ($query) => $query->withCount('questions')])
            ->orderByDesc('last_played_at')
            ->orderByDesc('id');
    }

    /**
     * PRD §5/§7: unpublished quizzes show as "Unavailable", without "Play again".
     * Owner decision M4 #1: the creator, who can still play their own unpublished quiz,
     * sees "Unpublished" with "Play again".
     *
     * @return 'available'|'unpublished'|'unavailable'
     */
    public static function availability(Quiz $quiz, User $user): string
    {
        return match (true) {
            $quiz->status === QuizStatus::Published => 'available',
            $quiz->isCreatedBy($user) => 'unpublished',
            default => 'unavailable',
        };
    }

    /**
     * The sidebar: the 5 most recently attempted quizzes (PRD §7 layout). Labels as in
     * My plays: "Unavailable", or "Unpublished" for the creator (owner decision M4 #1).
     *
     * @return list<array{ulid: string, title: string, passed: bool, availability: string}>
     */
    public static function recent(User $user, int $limit = 5): array
    {
        // Runs on every signed-in page: only the columns the sidebar needs, no counts.
        return QuizUserStat::query()
            ->where('user_id', $user->id)
            ->with(['quiz:id,ulid,title,status,user_id'])
            ->orderByDesc('last_played_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (QuizUserStat $stat) => [
                'ulid' => $stat->quiz->ulid,
                'title' => $stat->quiz->title,
                'passed' => $stat->passed,
                'availability' => self::availability($stat->quiz, $user),
            ])
            ->values()
            ->all();
    }
}
