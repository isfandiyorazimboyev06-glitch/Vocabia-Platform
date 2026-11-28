<?php

namespace App\Modules\Quizzes\Http\Controllers;

use App\Modules\Quizzes\Actions\DeleteDraft;
use App\Modules\Quizzes\Actions\SaveDraft;
use App\Modules\Quizzes\Http\Requests\SaveDraftRequest;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Draft authoring (PRD §5, §10): create, edit, delete. Authorization is on the routes
 * (QuizPolicy): only the creator, and only while the quiz is a draft.
 */
final class QuizController
{
    public function create(): Response
    {
        return Inertia::render('quizzes/Create');
    }

    public function store(SaveDraftRequest $request, SaveDraft $saveDraft): RedirectResponse
    {
        $quiz = $saveDraft->handle($request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved.']);

        return to_route('studio.quizzes.edit', $quiz);
    }

    public function edit(Quiz $quiz): Response
    {
        return Inertia::render('quizzes/Edit', [
            'quiz' => [
                'id' => $quiz->id,
                'title' => $quiz->title,
                'description' => $quiz->description,
                'mode' => $quiz->mode?->value,
                'seconds_per_question' => $quiz->seconds_per_question,
                'questions' => $quiz->questions->map(fn (Question $question) => [
                    'id' => $question->id,
                    'prompt' => $question->prompt,
                    'options' => $question->options,
                    'correct_option_index' => $question->correct_option_index,
                ]),
            ],
        ]);
    }

    public function update(SaveDraftRequest $request, Quiz $quiz, SaveDraft $saveDraft): RedirectResponse
    {
        $saveDraft->handle($request->user(), $request->validated(), $quiz);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved.']);

        return to_route('studio.quizzes.edit', $quiz);
    }

    public function destroy(Request $request, Quiz $quiz, DeleteDraft $deleteDraft): RedirectResponse
    {
        $deleteDraft->handle($quiz);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft deleted.']);

        return to_route('studio.index');
    }
}
