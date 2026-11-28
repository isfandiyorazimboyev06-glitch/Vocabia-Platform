<?php

namespace App\Modules\Quizzes\Enums;

/**
 * PRD §6: strict (server-authoritative) or casual (client-checked).
 */
enum QuizMode: string
{
    case Strict = 'strict';
    case Casual = 'casual';
}
