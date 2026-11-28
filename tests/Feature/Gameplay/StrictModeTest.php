<?php

use App\Modules\Gameplay\Actions\AnswerStrictQuestion;
use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 10:00:00.000');
    $this->player = User::factory()->create();
    $this->actingAs($this->player);
    $this->quiz = strictQuiz(); // 5 questions, 5 s per question; grace 1.5 s (Q11)
    $this->runId = $this->postJson("/q/{$this->quiz->ulid}/runs")->json('run');
});

function answerAfter(int $ms, array $body): TestResponse
{
    Carbon::setTestNow(now()->addMilliseconds($ms));

    return test()->postJson('/runs/'.test()->runId.'/answers', withNumber(test()->runId, $body));
}

// PRD §6: correct answer → verdict + next question, current_issued_at reset.
it('moves to the next question after a correct answer', function () {
    $response = answerAfter(2000, ['displayed_index' => correctDisplayedIndex($this->runId)])->assertOk();

    $run = QuizRun::query()->find($this->runId);
    expect($response->json('verdict'))->toBe('correct')
        ->and($response->json('question.number'))->toBe(2)
        ->and($response->json('question'))->not->toHaveKey('correct_option_index')
        ->and($run->current_index)->toBe(1)
        ->and($run->reached)->toBe(1)
        ->and($run->current_issued_at->equalTo(now()))->toBeTrue();
});

// The next question's clock starts when it is issued, not when the answer arrived: time
// spent waiting for the run lock or processing isn't charged to the player.
it('starts the next question’s clock when it is issued', function () {
    $arrived = now()->addMilliseconds(2000);
    Carbon::setTestNow(now()->addMilliseconds(2400)); // processed 400 ms after arrival

    app(AnswerStrictQuestion::class)->handle(
        QuizRun::query()->find($this->runId),
        1,
        correctDisplayedIndex($this->runId),
        null,
        $arrived,
    );

    expect(QuizRun::query()->find($this->runId)->current_issued_at->equalTo(now()))->toBeTrue();
});

it('passes the run when every question is answered correctly', function () {
    foreach (range(1, 4) as $ignored) {
        answerAfter(1000, ['displayed_index' => correctDisplayedIndex($this->runId)])->assertJsonPath('verdict', 'correct');
    }

    $response = answerAfter(1000, ['displayed_index' => correctDisplayedIndex($this->runId)]);

    $response->assertJsonPath('result.status', 'passed')->assertJsonPath('result.reached', 5)->assertJsonPath('result.total', 5);
    expect(QuizRun::query()->find($this->runId)->status)->toBe(RunStatus::Passed);
});

// PRD §6 sudden death: a wrong answer ends the run, with no correct answer revealed.
it('fails the run on a wrong answer without revealing the correct one', function () {
    answerAfter(1000, ['displayed_index' => correctDisplayedIndex($this->runId)]);
    $response = answerAfter(1000, ['displayed_index' => wrongDisplayedIndex($this->runId)])->assertOk();

    $response->assertJsonPath('verdict', 'wrong_answer')
        ->assertJsonPath('result.status', 'failed')
        ->assertJsonPath('result.failure_reason', 'wrong_answer')
        ->assertJsonPath('result.reached', 1);
    expect($response->getContent())->not->toContain('correct_option')
        ->and($response->json())->not->toHaveKey('question');
});

// PRD §6 timing: the server's clock decides (limit 5 s + grace 1.5 s).
it('accepts answers in time and inside the grace period', function (int $ms) {
    answerAfter($ms, ['displayed_index' => correctDisplayedIndex($this->runId)])->assertJsonPath('verdict', 'correct');
})->with(['in time' => 4999, 'exactly at the limit' => 5000, 'inside grace' => 6000, 'last ms of grace' => 6500]);

it('counts an answer beyond the grace period as a timeout, whatever was clicked', function () {
    $response = answerAfter(6501, ['displayed_index' => correctDisplayedIndex($this->runId)]);

    $response->assertJsonPath('verdict', 'timeout')->assertJsonPath('result.failure_reason', 'timeout');
    $answer = QuizRun::query()->find($this->runId)->answers()->sole();
    expect($answer->failure_reason)->toBe(FailureReason::Timeout)
        ->and($answer->chosen_option_index)->toBeNull()
        ->and($answer->time_ms)->toBe(5000); // Q4: the configured limit
});

it('records a client-reported timeout with the configured limit as time (Q4)', function () {
    answerAfter(5100, ['reason' => 'timeout'])->assertJsonPath('verdict', 'timeout');

    expect(QuizRun::query()->find($this->runId)->answers()->sole()->time_ms)->toBe(5000);
});

// PRD §6 focus loss ends the run.
it('fails the run when the tab was left', function () {
    answerAfter(1500, ['reason' => 'focus_lost'])->assertJsonPath('verdict', 'focus_lost');

    $run = QuizRun::query()->find($this->runId);
    expect($run->failure_reason)->toBe(FailureReason::FocusLost)
        ->and($run->answers()->sole()->time_ms)->toBe(1500);
});

// PRD §4 run_answers: original option index, correctness, server-measured time.
it('writes a run_answers row per answer with the original option index', function () {
    $question = currentQuestion($this->runId);
    answerAfter(2345, ['displayed_index' => correctDisplayedIndex($this->runId)]);

    $answer = QuizRun::query()->find($this->runId)->answers()->sole();
    expect($answer->question_id)->toBe($question->id)
        ->and($answer->chosen_option_index)->toBe($question->correct_option_index)
        ->and($answer->is_correct)->toBeTrue()
        ->and($answer->failure_reason)->toBeNull()
        ->and($answer->time_ms)->toBe(2345);
});

it('rejects answers to a finished run', function () {
    answerAfter(1000, ['reason' => 'focus_lost']);

    answerAfter(1000, ['displayed_index' => 0])->assertConflict();
    expect(QuizRun::query()->find($this->runId)->answers()->count())->toBe(1);
});

it('validates the answer body', function (array $body) {
    answerAfter(1000, $body)->assertUnprocessable();
})->with([
    'nothing' => [[]],
    'both' => [['displayed_index' => 0, 'reason' => 'timeout']],
    'index out of range' => [['displayed_index' => 4]],
    'unknown reason' => [['reason' => 'boredom']],
    'no question number' => [['number' => null, 'displayed_index' => 0]],
    'question number zero' => [['number' => 0, 'displayed_index' => 0]],
]);

// Owner decision M3a #4: an answer names its question, so a retried or double-sent
// answer isn't scored against the next question.
it('rejects a double-sent answer instead of scoring it against the next question', function () {
    $body = ['number' => 1, 'displayed_index' => correctDisplayedIndex($this->runId)];
    answerAfter(1000, $body)->assertJsonPath('verdict', 'correct');

    answerAfter(100, $body)->assertConflict();

    $run = QuizRun::query()->find($this->runId);
    expect($run->status)->toBe(RunStatus::InProgress)
        ->and($run->current_index)->toBe(1)
        ->and($run->answers()->count())->toBe(1);
});

it('rejects an answer for a question the run hasn’t reached', function (array $body) {
    answerAfter(1000, $body)->assertConflict();

    $run = QuizRun::query()->find($this->runId);
    expect($run->status)->toBe(RunStatus::InProgress)
        ->and($run->current_index)->toBe(0)
        ->and($run->answers()->count())->toBe(0);
})->with([
    'an answer' => [['number' => 2, 'displayed_index' => 0]],
    'a timeout report' => [['number' => 3, 'reason' => 'timeout']],
]);

it('rejects the casual submit endpoint for a strict run', function () {
    $this->postJson("/runs/{$this->runId}/submit", ['answers' => [['question_id' => 1, 'chosen_option_index' => 0, 'time_ms' => 1]]])
        ->assertConflict();
});
