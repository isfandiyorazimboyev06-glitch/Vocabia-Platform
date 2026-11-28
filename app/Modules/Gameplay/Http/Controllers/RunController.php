<?php

namespace App\Modules\Gameplay\Http\Controllers;

use App\Modules\Gameplay\Actions\AnswerStrictQuestion;
use App\Modules\Gameplay\Actions\StartRun;
use App\Modules\Gameplay\Actions\SubmitCasualRun;
use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Http\Requests\CasualSubmitRequest;
use App\Modules\Gameplay\Http\Requests\StrictAnswerRequest;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Gameplay\Support\RunPresenter;
use App\Modules\Identity\Actions\CurrentGuestToken;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Run endpoints (PRD §6, §10). JSON for the play screen. The arrival time is captured
 * as the action starts, before the run lock, because strict timing is decided by the
 * server's clock (routing and validation before it take milliseconds, well inside the
 * grace).
 */
final class RunController
{
    public function __construct(private readonly CurrentGuestToken $guestToken) {}

    /**
     * POST /q/{quiz:ulid}/runs
     */
    public function start(Request $request, Quiz $quiz, StartRun $startRun): JsonResponse
    {
        $run = $startRun->handle($quiz, $request->user(), $this->guestToken->handle($request));

        // Drafts and unpublished quizzes don't exist for other players (PRD §10).
        abort_if($run === null, 404);

        $quiz = $run->quiz;
        $payload = [
            'run' => $run->id,
            'mode' => $run->mode->value,
            'seconds_per_question' => $quiz->seconds_per_question,
            'total' => $run->questionCount(),
            'is_test_run' => $run->is_test_run,
        ];

        if ($run->mode === QuizMode::Strict) {
            $first = $quiz->questions()->findOrFail($run->question_order[0]);
            $payload['question'] = RunPresenter::strictQuestion($run, $first);
        } else {
            $payload['salt'] = $run->salt;
            $payload['questions'] = RunPresenter::casualQuestions($run, $quiz->questions()->get());
        }

        return response()->json($payload, 201);
    }

    /**
     * POST /runs/{run}/answers (strict)
     */
    public function answer(StrictAnswerRequest $request, QuizRun $run, AnswerStrictQuestion $answer): JsonResponse
    {
        $receivedAt = now();
        $this->ensureOwner($request, $run);

        return response()->json($answer->handle(
            $run,
            $request->integer('number'),
            $request->filled('displayed_index') ? $request->integer('displayed_index') : null,
            FailureReason::tryFrom((string) $request->input('reason')),
            $receivedAt,
        ));
    }

    /**
     * POST /runs/{run}/submit (casual)
     */
    public function submit(CasualSubmitRequest $request, QuizRun $run, SubmitCasualRun $submit): JsonResponse
    {
        $receivedAt = now();
        $this->ensureOwner($request, $run);

        /** @var list<array{question_id: int, chosen_option_index: int|null, reason?: string|null, time_ms: int}> $log */
        $log = $request->validated('answers');

        return response()->json($submit->handle($run, $log, $receivedAt));
    }

    /**
     * PRD §10: only the run's owner (user_id or guest_token). Q6: a guest who lost the
     * cookie can't resume the run → 403.
     */
    private function ensureOwner(Request $request, QuizRun $run): void
    {
        abort_unless($run->isOwnedBy($request->user(), $this->guestToken->handle($request)), 403);
    }
}
