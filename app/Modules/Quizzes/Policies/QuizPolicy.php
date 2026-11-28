<?php

namespace App\Modules\Quizzes\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;

/**
 * Creator Studio rules (PRD §5 "Allowed actions", §10 "Studio routes are creator-only").
 *
 * | Status      | Allowed actions                         |
 * |-------------|-----------------------------------------|
 * | draft       | Edit, Delete, Publish (Test play: M3)    |
 * | published   | Unpublish, Duplicate                     |
 * | unpublished | Publish again, Duplicate                 |
 */
final class QuizPolicy
{
    /**
     * The creator, whatever the status. For creator-only views of any quiz, e.g. the
     * Analytics stats page (PRD §7, §10). Not a permission to change anything.
     */
    public function manage(User $user, Quiz $quiz): bool
    {
        return $quiz->isCreatedBy($user);
    }

    public function update(User $user, Quiz $quiz): bool
    {
        return $quiz->isCreatedBy($user) && $quiz->status === QuizStatus::Draft;
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        return $quiz->isCreatedBy($user) && $quiz->status === QuizStatus::Draft;
    }

    public function publish(User $user, Quiz $quiz): bool
    {
        return $quiz->isCreatedBy($user)
            && in_array($quiz->status, [QuizStatus::Draft, QuizStatus::Unpublished], true);
    }

    public function unpublish(User $user, Quiz $quiz): bool
    {
        return $quiz->isCreatedBy($user) && $quiz->status === QuizStatus::Published;
    }

    public function duplicate(User $user, Quiz $quiz): bool
    {
        return $quiz->isCreatedBy($user)
            && in_array($quiz->status, [QuizStatus::Published, QuizStatus::Unpublished], true);
    }
}
