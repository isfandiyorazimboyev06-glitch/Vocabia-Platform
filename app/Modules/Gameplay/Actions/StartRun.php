<?php

namespace App\Modules\Gameplay\Actions;

use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Gameplay\Support\PlayAccess;
use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Actions\PublishQuiz;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * POST /q/{quiz}/runs (PRD §6 "Start"):
 *  1. close any in-progress run by the same player on this quiz (RunAbandoner, Q3)
 *  2. shuffle the question order, and (strict) each question's option order
 *  3. strict: issue the first question now (current_issued_at); casual: a random salt
 *
 * A draft gives a test run (Q1). The quiz row is locked, so concurrent starts by the same
 * player end with exactly one in-progress run.
 */
final class StartRun
{
    /**
     * Retries on PostgreSQL deadlocks / serialization failures: starts, answers and
     * bookkeeping lock runs and quizzes, and a player can hit two of them at once
     * (e.g. two tabs).
     */
    private const TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private readonly RunAbandoner $abandoner,
        private readonly PublishQuiz $publishQuiz,
    ) {}

    /**
     * Returns null when the player may not play this quiz (any run they still had open on
     * it is closed first, PRD §5 / Q3: a start counts as their next request).
     *
     * @throws ValidationException when a draft isn't complete enough to test-play
     */
    public function handle(Quiz $quiz, ?User $user, ?string $guestToken): ?QuizRun
    {
        if ($user === null && ($guestToken === null || $guestToken === '')) {
            throw new InvalidArgumentException('A run needs a user or a guest token.');
        }

        return DB::transaction(function () use ($quiz, $user, $guestToken) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            $now = now();

            QuizRun::query()
                ->where('quiz_id', $quiz->id)
                ->where('status', RunStatus::InProgress)
                ->when(
                    $user !== null,
                    fn ($q) => $q->where('user_id', $user?->id),
                    fn ($q) => $q->whereNull('user_id')->where('guest_token', $guestToken),
                )
                ->lockForUpdate()
                ->get()
                ->each(fn (QuizRun $previous) => $this->abandoner->handle($previous, $now));

            if (! PlayAccess::canPlay($quiz, $user)) {
                return null;
            }

            // Test play needs a playable quiz: the same checks as publishing (owner
            // decision pending, M3a review). Published quizzes passed them already.
            if ($quiz->isDraft() && ($problems = $this->publishQuiz->problems($quiz)) !== []) {
                throw ValidationException::withMessages($problems);
            }

            $questionIds = $quiz->questions()->pluck('id')->shuffle()->values()->all();
            $strict = $quiz->mode === QuizMode::Strict;

            $run = new QuizRun;
            $run->forceFill([
                'quiz_id' => $quiz->id,
                'user_id' => $user?->id,
                'guest_token' => $user === null ? $guestToken : null,
                'mode' => $quiz->mode,
                'is_test_run' => $quiz->isDraft(),
                'question_order' => $questionIds,
                'option_orders' => $strict
                    ? collect($questionIds)->mapWithKeys(fn (int $id) => [$id => collect([0, 1, 2, 3])->shuffle()->values()->all()])->all()
                    : null,
                'salt' => $strict ? null : Str::random(32),
                'current_index' => 0,
                'current_issued_at' => $strict ? $now : null,
                'status' => RunStatus::InProgress,
                'reached' => 0,
                'started_at' => $now,
            ])->save();

            return $run->setRelation('quiz', $quiz);
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }
}
