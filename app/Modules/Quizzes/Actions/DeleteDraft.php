<?php

namespace App\Modules\Quizzes\Actions;

use App\Modules\Quizzes\Models\Quiz;
use LogicException;

/**
 * Hard-deletes a draft (PRD §5). Its questions (and, from M3, the creator's test runs)
 * go with it through `cascade on delete`. Published and unpublished quizzes can never
 * be deleted.
 */
final class DeleteDraft
{
    public function handle(Quiz $quiz): void
    {
        if (! $quiz->isDraft()) {
            throw new LogicException('Only drafts can be deleted.');
        }

        $quiz->delete();
    }
}
