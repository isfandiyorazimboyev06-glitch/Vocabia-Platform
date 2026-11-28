<?php

namespace App\Modules\Voting\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Actions\AdjustUpvotes;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Voting\Models\QuizVote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /q/{quiz}/vote (PRD §9): adds or removes the user's upvote. The vote row and
 * quizzes.upvotes_count change in the same transaction, with the quiz row locked so
 * concurrent votes (and a user's double click) are serialised.
 */
final class ToggleVote
{
    /** Retries PostgreSQL deadlocks / serialization failures. */
    private const TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private readonly VoteRules $rules,
        private readonly AdjustUpvotes $adjustUpvotes,
    ) {}

    /**
     * @return bool whether the user has voted after the toggle
     *
     * @throws ValidationException when the rules refuse the toggle (key `vote`)
     */
    public function handle(Quiz $quiz, User $user): bool
    {
        return DB::transaction(function () use ($quiz, $user) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            $vote = QuizVote::query()->where(['user_id' => $user->id, 'quiz_id' => $quiz->id])->first();

            if ($refusal = $this->rules->refusal($quiz, $user, $vote !== null)) {
                throw ValidationException::withMessages(['vote' => $refusal]);
            }

            if ($vote !== null) {
                $vote->delete();
                $this->adjustUpvotes->handle($quiz, -1);

                return false;
            }

            $vote = new QuizVote;
            $vote->forceFill(['user_id' => $user->id, 'quiz_id' => $quiz->id])->save();
            $this->adjustUpvotes->handle($quiz, 1);

            return true;
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }
}
