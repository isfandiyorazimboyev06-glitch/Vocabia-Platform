<?php

use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Question;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->quiz = casualQuiz(); // 5 questions, 5 s per question
    $this->runId = $this->postJson("/q/{$this->quiz->ulid}/runs")->json('run');
});

function submitLog(array $log): TestResponse
{
    return test()->postJson('/runs/'.test()->runId.'/submit', ['answers' => $log]);
}

it('passes when every question is answered correctly', function () {
    submitLog(correctCasualLog($this->runId))
        ->assertOk()
        ->assertJsonPath('result.status', 'passed')
        ->assertJsonPath('result.reached', 5);

    expect(QuizRun::query()->find($this->runId)->answers()->count())->toBe(5);
});

// PRD §6: the server re-checks correctness; tampering with the answers can't pass.
it('re-checks answers on the server and rejects tampered ones', function () {
    $log = correctCasualLog($this->runId);
    $question = Question::query()->find($log[2]['question_id']);
    $log[2]['chosen_option_index'] = ($question->correct_option_index + 1) % 4; // claims "correct" client-side

    $response = submitLog(array_slice($log, 0, 3));

    $response->assertJsonPath('result.status', 'failed')
        ->assertJsonPath('result.failure_reason', 'wrong_answer')
        ->assertJsonPath('result.reached', 2);
    // PRD §6: the correct answer is never revealed, also not in a failed casual result.
    expect($response->json('result'))->toHaveKeys(['status', 'failure_reason', 'reached', 'total', 'attempt', 'best'])
        ->and(array_keys($response->json('result')))->toHaveCount(6)
        ->and($response->getContent())->not->toContain('correct_option');
});

it('trusts reported timeout and focus-lost reasons', function (string $reason) {
    $log = correctCasualLog($this->runId, 2);
    $log[] = ['question_id' => QuizRun::query()->find($this->runId)->question_order[2], 'chosen_option_index' => null, 'reason' => $reason, 'time_ms' => 900];

    submitLog($log)->assertJsonPath('result.failure_reason', $reason)->assertJsonPath('result.reached', 2);
})->with(['timeout', 'focus_lost']);

// Q4: casual has no grace; a reported time over seconds × 1000 is a timeout.
it('treats a reported time over the limit as a timeout', function (int $ms, string $status) {
    // On the last answer, so a timeout doesn't leave later answers in the log.
    $log = correctCasualLog($this->runId);
    $log[4]['time_ms'] = $ms;

    submitLog($log)->assertJsonPath('result.status', $status);
})->with(['at the limit' => [5000, 'passed'], 'one ms over' => [5001, 'failed']]);

it('rejects an incomplete log that never failed', function () {
    submitLog(correctCasualLog($this->runId, 4))->assertUnprocessable();

    expect(QuizRun::query()->find($this->runId)->status)->toBe(RunStatus::InProgress)
        ->and(QuizRun::query()->find($this->runId)->answers()->count())->toBe(0);
});

it('rejects answers after the run already ended', function () {
    $log = correctCasualLog($this->runId);
    $log[1]['reason'] = 'focus_lost';
    $log[1]['chosen_option_index'] = null;

    submitLog($log)->assertUnprocessable();
});

it('rejects questions that are not part of the run, and repeated questions', function () {
    $foreign = Question::factory()->create();
    $log = correctCasualLog($this->runId);

    submitLog([...array_slice($log, 0, 4), ['question_id' => $foreign->id, 'chosen_option_index' => 0, 'time_ms' => 1]])
        ->assertUnprocessable();
    submitLog([$log[0], $log[0]])->assertUnprocessable();
});

it('accepts only one submission per run', function () {
    submitLog(correctCasualLog($this->runId))->assertOk();

    submitLog(correctCasualLog($this->runId))->assertConflict();
});

it('rejects the strict answer endpoint for a casual run', function () {
    $this->postJson("/runs/{$this->runId}/answers", ['number' => 1, 'displayed_index' => 0])->assertConflict();
});

it('stores reported times and original option indexes', function () {
    $log = correctCasualLog($this->runId, timeMs: 3210);

    submitLog($log);

    $answers = QuizRun::query()->find($this->runId)->answers()->get();
    expect($answers->pluck('time_ms')->unique()->all())->toBe([3210])
        ->and($answers->every(fn ($a) => $a->is_correct && $a->failure_reason === null))->toBeTrue();
});

it('forbids anyone but the run’s owner from submitting', function () {
    $this->actingAs(User::factory()->create());

    submitLog(correctCasualLog($this->runId))->assertForbidden();
    expect(QuizRun::query()->find($this->runId)->status)->toBe(RunStatus::InProgress);
});

it('scores an answer index sent as a string like a number', function () {
    $log = array_map(fn ($e) => [...$e, 'chosen_option_index' => (string) $e['chosen_option_index']], correctCasualLog($this->runId));

    submitLog($log)->assertJsonPath('result.status', 'passed');
});
