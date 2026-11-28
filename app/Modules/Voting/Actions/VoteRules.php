<?php

namespace App\Modules\Voting\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Voting\Models\QuizVote;

/**
 * Who may toggle a vote (PRD §9, Q7): signed-in users, not on their own quiz, only on
 * published, listed quizzes. On an unlisted quiz an existing vote can be removed but not
 * added again. Public so the quiz page (Discovery) can show the vote state.
 */
final class VoteRules
{
    private const UNLISTED = 'Voting is only open on listed quizzes.';

    /**
     * Why toggling is refused for this user, or null if it's allowed.
     */
    public function refusal(Quiz $quiz, User $user, bool $hasVoted): ?string
    {
        if ($quiz->isCreatedBy($user)) {
            return 'You can’t vote on your own quiz.';
        }

        if ($quiz->status !== QuizStatus::Published) {
            return 'Voting is closed for this quiz.';
        }

        if (! $quiz->is_listed && ! $hasVoted) {
            return self::UNLISTED;
        }

        return null;
    }

    /**
     * The quiz page's vote button. Guests may press it (it prompts Google sign-in,
     * PRD §3).
     *
     * @return array{voted: bool, can_toggle: bool, note: string|null}
     */
    public function state(Quiz $quiz, ?User $user): array
    {
        if ($user === null) {
            // Guests may press it (sign-in). Q7: say up front that an unlisted quiz
            // takes no new votes.
            return ['voted' => false, 'can_toggle' => true, 'note' => $quiz->is_listed ? null : self::UNLISTED];
        }

        $voted = QuizVote::query()->where(['user_id' => $user->id, 'quiz_id' => $quiz->id])->exists();
        $refusal = $this->refusal($quiz, $user, $voted);

        // Q7: explain why the vote can only be removed.
        $note = $refusal ?? ($voted && ! $quiz->is_listed
            ? 'This quiz is unlisted: you can remove your vote but not vote again.'
            : null);

        return ['voted' => $voted, 'can_toggle' => $refusal === null, 'note' => $note];
    }
}
