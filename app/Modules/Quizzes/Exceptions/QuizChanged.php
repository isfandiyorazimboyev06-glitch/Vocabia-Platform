<?php

namespace App\Modules\Quizzes\Exceptions;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use LogicException;

/**
 * The quiz changed since the page was loaded, e.g. it was published or unpublished in
 * another tab, so the action no longer applies. Shown as a message in Creator Studio
 * instead of an error page. Not "back": from the editor that would be the edit page of
 * a quiz that is no longer a draft, which the creator may not open any more.
 */
final class QuizChanged extends LogicException
{
    public function render(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $this->getMessage()]);

        return to_route('studio.index', status: 303);
    }
}
