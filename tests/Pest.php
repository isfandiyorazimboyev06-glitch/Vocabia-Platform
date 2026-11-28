<?php

use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests (PRD §12) run on in-memory SQLite by default (phpunit.xml).
| Tests in the `pgsql` group run only via `make test-pgsql` (Q10).
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Concurrency tests (pgsql group) need committed data that other processes can see, so
// they truncate tables instead of wrapping each test in a transaction.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

/*
| Gameplay helpers (shared by tests/Feature/Gameplay).
*/

/** The current strict question of a run, as stored on the server. */
function currentQuestion(string $runId): Question
{
    $run = QuizRun::query()->findOrFail($runId);

    return Question::query()->findOrFail($run->question_order[$run->current_index]);
}

/** The displayed position of the correct option for the run's current strict question. */
function correctDisplayedIndex(string $runId): int
{
    $run = QuizRun::query()->findOrFail($runId);
    $question = currentQuestion($runId);

    return (int) array_search($question->correct_option_index, $run->option_orders[$question->id], true);
}

/**
 * A strict answer body for the run's current question: adds `number` (owner decision
 * M3a #4) unless the body sets it.
 */
function withNumber(string $runId, array $body): array
{
    return $body + ['number' => QuizRun::query()->findOrFail($runId)->current_index + 1];
}

/** A displayed position holding a wrong option. */
function wrongDisplayedIndex(string $runId): int
{
    return (correctDisplayedIndex($runId) + 1) % 4;
}

/** A published strict quiz with 5 questions and a 5-second timer. */
function strictQuiz(array $attributes = []): Quiz
{
    return Quiz::factory()->published()->create(['seconds_per_question' => 5, ...$attributes]);
}

/** A published casual quiz with 5 questions and a 5-second timer. */
function casualQuiz(array $attributes = []): Quiz
{
    return Quiz::factory()->published()->casual()->create(['seconds_per_question' => 5, ...$attributes]);
}

/** A casual answer log: the given number of correct answers in play order. */
function correctCasualLog(string $runId, ?int $count = null, int $timeMs = 1200): array
{
    $run = QuizRun::query()->findOrFail($runId);
    $ids = array_slice($run->question_order, 0, $count);

    return array_map(fn (int $id) => [
        'question_id' => $id,
        'chosen_option_index' => Question::query()->findOrFail($id)->correct_option_index,
        'time_ms' => $timeMs,
    ], $ids);
}
