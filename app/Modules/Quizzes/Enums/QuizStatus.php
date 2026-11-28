<?php

namespace App\Modules\Quizzes\Enums;

/**
 * PRD §5 lifecycle: draft (editable) → published (immutable) ⇄ unpublished.
 */
enum QuizStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Unpublished = 'unpublished';
}
