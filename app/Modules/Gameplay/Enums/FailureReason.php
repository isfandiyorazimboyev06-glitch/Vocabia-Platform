<?php

namespace App\Modules\Gameplay\Enums;

/**
 * PRD §4/§6: why a run (or a single answer) failed. Sudden death: any of these ends it.
 */
enum FailureReason: string
{
    case WrongAnswer = 'wrong_answer';
    case Timeout = 'timeout';
    case FocusLost = 'focus_lost';
}
