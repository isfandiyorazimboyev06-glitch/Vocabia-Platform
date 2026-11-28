<?php

use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Actions\UnpublishQuiz;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => Carbon::setTestNow('2026-12-01 10:00:00.000'));

// PRD §6 start step 2 + Q3: starting again closes the previous run with the RunAbandoner rules.
it('abandons the previous run when the player starts again before its deadline', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());
    $first = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');

    Carbon::setTestNow(now()->addSeconds(2));
    $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated();

    expect(QuizRun::query()->find($first)->status)->toBe(RunStatus::Abandoned)
        ->and($quiz->refresh()->runs_count)->toBe(0) // abandoned runs aren't counted
        ->and(QuizRun::query()->where('status', 'in_progress')->count())->toBe(1);
});

it('finalizes the previous strict run as failed/timeout when its deadline has passed (Q3, Q4)', function () {
    $quiz = strictQuiz(); // 5 s + 1.5 s grace
    $this->actingAs(User::factory()->create());
    $first = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');

    Carbon::setTestNow(now()->addMilliseconds(6501));
    $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated();

    $run = QuizRun::query()->find($first);
    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->failure_reason)->toBe(FailureReason::Timeout)
        ->and($run->answers()->sole()->time_ms)->toBe(5000)
        ->and($quiz->refresh()->runs_count)->toBe(1)
        ->and(QuizUserStat::query()->sole()->attempts)->toBe(1);
});

it('only closes the same player’s runs on the same quiz', function () {
    $quiz = strictQuiz();
    $other = strictQuiz();
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $aliceRun = $this->actingAs($alice)->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $aliceOther = $this->actingAs($alice)->postJson("/q/{$other->ulid}/runs")->json('run');
    $this->actingAs($bob)->postJson("/q/{$quiz->ulid}/runs");

    expect(QuizRun::query()->find($aliceRun)->status)->toBe(RunStatus::InProgress)
        ->and(QuizRun::query()->find($aliceOther)->status)->toBe(RunStatus::InProgress);
});

// PRD §5 unpublishing effects + Q3: other players' runs close on their next request.
it('closes other players’ runs on their next request after unpublishing', function (int $afterMs, string $status) {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    app(UnpublishQuiz::class)->handle($quiz);

    Carbon::setTestNow(now()->addMilliseconds($afterMs));
    $response = $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => correctDisplayedIndex($runId)]));

    $response->assertOk()->assertJsonPath('verdict', 'unavailable')->assertJsonPath('result.status', $status);
    expect(QuizRun::query()->find($runId)->status->value)->toBe($status);
})->with(['before the deadline' => [1000, 'abandoned'], 'after the deadline' => [6501, 'failed']]);

it('closes the run after unpublishing even when the answer is stale', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    app(UnpublishQuiz::class)->handle($quiz);

    $this->postJson("/runs/{$runId}/answers", ['number' => 3, 'displayed_index' => 0])
        ->assertOk()
        ->assertJsonPath('verdict', 'unavailable');
    expect(QuizRun::query()->find($runId)->status->value)->toBe('abandoned');
});

it('closes casual runs too after unpublishing', function () {
    $quiz = casualQuiz();
    $this->actingAs(User::factory()->create());
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    app(UnpublishQuiz::class)->handle($quiz);

    $this->postJson("/runs/{$runId}/submit", ['answers' => correctCasualLog($runId)])
        ->assertJsonPath('verdict', 'unavailable')
        ->assertJsonPath('result.status', 'abandoned');
});

it('lets the creator keep playing their own unpublished quiz', function () {
    $quiz = strictQuiz();
    $this->actingAs($quiz->creator);
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    app(UnpublishQuiz::class)->handle($quiz);

    $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => correctDisplayedIndex($runId)]))
        ->assertJsonPath('verdict', 'correct');
});

// PRD §10 + Q6: run endpoints accept requests only from the run's owner.
it('forbids anyone but the run’s owner', function () {
    $quiz = strictQuiz();
    $owner = User::factory()->create();
    $runId = $this->actingAs($owner)->postJson("/q/{$quiz->ulid}/runs")->json('run');

    $this->actingAs(User::factory()->create())
        ->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => 0]))
        ->assertForbidden();
    expect(QuizRun::query()->find($runId)->answers()->count())->toBe(0);
});

// Ownership is checked before validation: a stranger gets 403 even with a malformed body.
it('forbids a stranger before looking at the request body', function (string $mode) {
    $quiz = $mode === 'strict' ? strictQuiz() : casualQuiz();
    $runId = $this->actingAs(User::factory()->create())->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $endpoint = $mode === 'strict' ? 'answers' : 'submit';

    $this->actingAs(User::factory()->create())
        ->postJson("/runs/{$runId}/{$endpoint}", ['nonsense' => true])
        ->assertForbidden();
})->with(['strict', 'casual']);

it('forbids a guest who lost their cookie from resuming the run (Q6)', function () {
    $quiz = strictQuiz();
    $this->withCredentials()->withCookie('guest_token', str_repeat('g', 40));
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');

    // Same guest: allowed.
    $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => correctDisplayedIndex($runId)]))->assertOk();

    // Cookie lost: a new token is issued and the run can't be resumed.
    $this->defaultCookies = [];
    $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => 0]))->assertForbidden();

    // Another guest's token: forbidden too.
    $this->withCookie('guest_token', str_repeat('h', 40));
    $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => 0]))->assertForbidden();
});

it('forbids a signed-in user from answering a guest run', function () {
    $quiz = strictQuiz();
    $runId = $this->withCredentials()->withCookie('guest_token', str_repeat('g', 40))
        ->postJson("/q/{$quiz->ulid}/runs")->json('run');

    $this->actingAs(User::factory()->create())
        ->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => 0]))
        ->assertForbidden();
});

// Q5: only gameplay-affecting draft changes delete test runs.
it('deletes a draft’s test runs when gameplay changes, not for title or description', function (Closure $change, bool $deletes) {
    $quiz = Quiz::factory()->withQuestions(5)->create(['seconds_per_question' => 5]);
    $this->actingAs($quiz->creator)->postJson("/q/{$quiz->ulid}/runs")->assertCreated();

    $change($quiz);

    expect(QuizRun::query()->where('quiz_id', $quiz->id)->exists())->toBe(! $deletes);
})->with([
    'title' => [fn (Quiz $q) => $q->update(['title' => 'New title']), false],
    'description' => [fn (Quiz $q) => $q->update(['description' => 'New description']), false],
    'timer' => [fn (Quiz $q) => $q->update(['seconds_per_question' => 7]), true],
    'mode' => [fn (Quiz $q) => $q->update(['mode' => 'casual']), true],
    'prompt' => [fn (Quiz $q) => $q->questions()->first()->update(['prompt' => 'Changed?']), true],
    'options' => [fn (Quiz $q) => $q->questions()->first()->update(['options' => ['w', 'x', 'y', 'z']]), true],
    'correct answer' => [fn (Quiz $q) => $q->questions()->first()->update(['correct_option_index' => ($q->questions()->first()->correct_option_index + 1) % 4]), true],
    'question added' => [fn (Quiz $q) => $q->questions()->create(['position' => 9, 'prompt' => 'p', 'options' => ['a', 'b', 'c', 'd']]), true],
    'question removed' => [fn (Quiz $q) => $q->questions()->first()->delete(), true],
]);

it('deletes test runs when gameplay changes are saved through the editor (Q5)', function () {
    $quiz = Quiz::factory()->withQuestions(5)->create(['seconds_per_question' => 5]);
    $this->actingAs($quiz->creator)->postJson("/q/{$quiz->ulid}/runs");
    $questions = $quiz->questions->map(fn ($q) => $q->only(['id', 'prompt', 'options', 'correct_option_index']))->all();

    // Saving without gameplay changes keeps them…
    $this->put("/studio/quizzes/{$quiz->id}", ['title' => 'Renamed', 'mode' => 'strict', 'seconds_per_question' => 5, 'questions' => $questions]);
    expect(QuizRun::query()->count())->toBe(1);

    // …changing a prompt deletes them.
    $questions[0]['prompt'] = 'A different prompt';
    $this->put("/studio/quizzes/{$quiz->id}", ['title' => 'Renamed', 'mode' => 'strict', 'seconds_per_question' => 5, 'questions' => $questions]);
    expect(QuizRun::query()->count())->toBe(0);
});

it('never deletes normal runs when a quiz changes', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create())->postJson("/q/{$quiz->ulid}/runs");

    $quiz->update(['title' => 'x']);
    $quiz->questions()->first()->update(['prompt' => 'p2']);

    expect(QuizRun::query()->count())->toBe(1);
});

// PRD §5: deleting a draft cascades the creator's test runs.
it('deletes test runs together with their draft', function () {
    $quiz = Quiz::factory()->withQuestions(5)->create(['seconds_per_question' => 5]);
    $this->actingAs($quiz->creator)->postJson("/q/{$quiz->ulid}/runs");

    $this->delete("/studio/quizzes/{$quiz->id}");

    expect(QuizRun::query()->count())->toBe(0);
});

// M3a review fixes ------------------------------------------------------------------

// Q5 through the real editor path: removing a question deletes the draft's test runs
// (the Studio deletes removed questions; their events must fire).
it('deletes test runs when a question is removed in the editor, keeping data consistent', function () {
    $quiz = Quiz::factory()->withQuestions(6)->create(['seconds_per_question' => 5]);
    $this->actingAs($quiz->creator);
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => correctDisplayedIndex($runId)])); // writes a run_answers row

    $kept = $quiz->questions->take(5)->map(fn ($q) => $q->only(['id', 'prompt', 'options', 'correct_option_index']))->values()->all();
    $this->put("/studio/quizzes/{$quiz->id}", ['title' => $quiz->title, 'mode' => 'strict', 'seconds_per_question' => 5, 'questions' => $kept])
        ->assertRedirect();

    expect(QuizRun::query()->count())->toBe(0)
        ->and($quiz->questions()->count())->toBe(5);
});

// PRD §4: run_answers.question_id is a plain foreign key, so answers are never silently lost.
it('refuses to delete a question that has recorded answers', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $question = currentQuestion($runId);
    $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => correctDisplayedIndex($runId)]));

    expect(fn () => DB::table('questions')->where('id', $question->id)->delete())
        ->toThrow(QueryException::class);
});

// PRD §5 + Q3: a start is also "the next request" — the old run is closed even though
// the start itself is refused.
it('closes a player’s open run when they try to start an unpublished quiz', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    app(UnpublishQuiz::class)->handle($quiz);

    $this->postJson("/q/{$quiz->ulid}/runs")->assertNotFound();

    expect(QuizRun::query()->find($runId)->status)->toBe(RunStatus::Abandoned);
});

// Test play needs a playable draft (same checks as publishing).
it('refuses to test-play an incomplete draft and says what is missing', function (Closure $breakIt, string $errorKey) {
    $quiz = Quiz::factory()->withQuestions(5)->create(['seconds_per_question' => 5]);
    $breakIt($quiz);

    $this->actingAs($quiz->creator)->postJson("/q/{$quiz->ulid}/runs")
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errorKey);

    expect(QuizRun::query()->count())->toBe(0);
})->with([
    'no questions' => [fn (Quiz $q) => $q->questions()->get()->each->delete(), 'questions'],
    'no correct option' => [fn (Quiz $q) => $q->questions()->first()->update(['correct_option_index' => null]), 'questions.0.correct_option_index'],
    'no mode' => [fn (Quiz $q) => $q->update(['mode' => null]), 'mode'],
    'no timer' => [fn (Quiz $q) => $q->update(['seconds_per_question' => null]), 'seconds_per_question'],
]);

// Owner decision M3: abandoned runs are not counted anywhere.
it('writes no counters or personal stats for abandoned runs', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());
    $this->postJson("/q/{$quiz->ulid}/runs");
    Carbon::setTestNow(now()->addSecond());
    $this->postJson("/q/{$quiz->ulid}/runs"); // abandons the first

    expect($quiz->refresh()->runs_count)->toBe(0)
        ->and(QuizUserStat::query()->count())->toBe(0);
});

// Q3 + Q4: an overdue run closed after unpublishing gets the timeout row and is counted.
it('finalizes an overdue run closed by unpublishing with a timeout row and bookkeeping', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    app(UnpublishQuiz::class)->handle($quiz);

    Carbon::setTestNow(now()->addMilliseconds(7000));
    $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => 0]))->assertJsonPath('result.failure_reason', 'timeout');

    $answer = QuizRun::query()->find($runId)->answers()->sole();
    expect($answer->failure_reason)->toBe(FailureReason::Timeout)
        ->and($answer->time_ms)->toBe(5000)
        ->and($quiz->refresh()->runs_count)->toBe(1)
        ->and(QuizUserStat::query()->sole()->attempts)->toBe(1);
});

it('counts a run failed by a reported focus loss before the deadline', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');

    $this->postJson("/runs/{$runId}/answers", withNumber($runId, ['reason' => 'focus_lost']))->assertJsonPath('result.status', 'failed');

    expect($quiz->refresh()->runs_count)->toBe(1)
        ->and(QuizUserStat::query()->sole()->attempts)->toBe(1);
});
