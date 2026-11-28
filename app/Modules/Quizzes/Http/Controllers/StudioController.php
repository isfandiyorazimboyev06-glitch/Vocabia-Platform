<?php

namespace App\Modules\Quizzes\Http\Controllers;

use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GET /studio: Creator Studio "My quizzes" (PRD §7). The creator's own quizzes only, most
 * recently changed first, no pagination (owner decision M2).
 */
final class StudioController
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $quizzes = Quiz::query()
            ->whereBelongsTo($user, 'creator')
            ->withCount('questions')
            ->latest('updated_at')
            ->latest('id')
            ->get()
            ->map(fn (Quiz $quiz) => [
                'id' => $quiz->id,
                'ulid' => $quiz->ulid,
                'title' => $quiz->title,
                'status' => $quiz->status->value,
                'is_listed' => $quiz->is_listed,
                'mode' => $quiz->mode?->value,
                'question_count' => $quiz->questions_count,
                'updated_at' => $quiz->updated_at?->toIso8601String(),
                'can' => [
                    'edit' => $user->can('update', $quiz),
                    'delete' => $user->can('delete', $quiz),
                    'publish' => $user->can('publish', $quiz),
                    'unpublish' => $user->can('unpublish', $quiz),
                    'duplicate' => $user->can('duplicate', $quiz),
                ],
            ]);

        return Inertia::render('quizzes/Studio', ['quizzes' => $quizzes]);
    }
}
