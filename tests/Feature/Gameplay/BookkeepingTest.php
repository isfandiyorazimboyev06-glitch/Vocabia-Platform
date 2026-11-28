<?php

use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/** Plays a strict run: $correct right answers, then (if fewer than 5) one wrong one. */
function playStrict(Quiz $quiz, int $correct): TestResponse
{
    $runId = test()->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $response = null;

    foreach (range(1, $correct) as $ignored) {
        $response = test()->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => correctDisplayedIndex($runId)]));
    }

    if ($correct < 5) {
        $response = test()->postJson("/runs/{$runId}/answers", withNumber($runId, ['displayed_index' => wrongDisplayedIndex($runId)]));
    }

    return $response;
}

// PRD §6 end-of-run bookkeeping: public counters for runs that aren't the creator's.
it('adds finished runs to the quiz counters', function () {
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());

    playStrict($quiz, 5);
    playStrict($quiz, 2);

    $quiz->refresh();
    expect([$quiz->runs_count, $quiz->passes_count, $quiz->reached_sum])->toBe([2, 1, 7]);
});

it('counts guest runs in the quiz counters', function () {
    $quiz = strictQuiz();
    $this->withCredentials()->withCookie('guest_token', str_repeat('g', 40));

    playStrict($quiz, 3);

    expect($quiz->refresh()->runs_count)->toBe(1)
        ->and(QuizUserStat::query()->count())->toBe(0); // guests have no personal stats
});

// PRD §6 + Q2: personal stats for signed-in users.
it('keeps personal stats: attempts, best, passed, first passed, last played', function () {
    Carbon::setTestNow('2026-12-01 10:00:00');
    $quiz = strictQuiz();
    $player = User::factory()->create();
    $this->actingAs($player);

    playStrict($quiz, 3)->assertJsonPath('result.attempt', 1)->assertJsonPath('result.best', 3);

    Carbon::setTestNow('2026-12-02 10:00:00');
    playStrict($quiz, 5)->assertJsonPath('result.attempt', 2)->assertJsonPath('result.best', 5);

    Carbon::setTestNow('2026-12-03 10:00:00');
    playStrict($quiz, 1)->assertJsonPath('result.attempt', 3)->assertJsonPath('result.best', 5);

    $stat = QuizUserStat::query()->sole();
    expect($stat->user_id)->toBe($player->id)
        ->and($stat->attempts)->toBe(3)
        ->and($stat->best_reached)->toBe(5)
        ->and($stat->passed)->toBeTrue()
        ->and($stat->first_passed_at->toDateString())->toBe('2026-12-02')
        ->and($stat->last_played_at->toDateString())->toBe('2026-12-03');
});

// Q2: the creator's runs on their own published quiz count in their personal stats only.
it('excludes the creator’s runs from the public counters but keeps their personal stats', function () {
    $quiz = strictQuiz();
    $this->actingAs($quiz->creator);

    playStrict($quiz, 5)->assertJsonPath('result.attempt', 1);

    $quiz->refresh();
    expect([$quiz->runs_count, $quiz->passes_count, $quiz->reached_sum])->toBe([0, 0, 0])
        ->and(QuizUserStat::query()->where('user_id', $quiz->creator->id)->sole()->attempts)->toBe(1);
});

// Q1 + owner decision M3: draft test runs touch no counters and no personal stats.
it('keeps draft test runs out of all stats', function () {
    $quiz = Quiz::factory()->withQuestions(5)->create(['seconds_per_question' => 5]);
    $this->actingAs($quiz->creator);

    playStrict($quiz, 5)
        ->assertJsonPath('result.status', 'passed')
        ->assertJsonPath('result.attempt', null);

    expect($quiz->refresh()->runs_count)->toBe(0)
        ->and(QuizUserStat::query()->count())->toBe(0)
        ->and(QuizRun::query()->sole()->is_test_run)->toBeTrue();
});

it('counts casual runs the same way', function () {
    $quiz = casualQuiz();
    $this->actingAs(User::factory()->create());

    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $this->postJson("/runs/{$runId}/submit", ['answers' => correctCasualLog($runId)])
        ->assertJsonPath('result.attempt', 1)
        ->assertJsonPath('result.best', 5);

    expect($quiz->refresh()->passes_count)->toBe(1);
});
