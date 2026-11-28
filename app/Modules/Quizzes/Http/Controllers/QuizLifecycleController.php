<?php

namespace App\Modules\Quizzes\Http\Controllers;

use App\Modules\Quizzes\Actions\DuplicateQuiz;
use App\Modules\Quizzes\Actions\PublishQuiz;
use App\Modules\Quizzes\Actions\UnpublishQuiz;
use App\Modules\Quizzes\Http\Requests\PublishQuizRequest;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Publish, unpublish and duplicate (PRD §5, §10). Authorization is on the routes.
 */
final class QuizLifecycleController
{
    public function publish(PublishQuizRequest $request, Quiz $quiz, PublishQuiz $publish): RedirectResponse
    {
        $publish->handle($quiz, $request->boolean('is_listed'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Quiz published.']);

        return to_route('studio.index');
    }

    public function unpublish(Quiz $quiz, UnpublishQuiz $unpublish): RedirectResponse
    {
        $unpublish->handle($quiz);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Quiz unpublished.']);

        return to_route('studio.index');
    }

    public function duplicate(Quiz $quiz, DuplicateQuiz $duplicate): RedirectResponse
    {
        $copy = $duplicate->handle($quiz);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Copied as a new draft.']);

        return to_route('studio.quizzes.edit', $copy);
    }
}
