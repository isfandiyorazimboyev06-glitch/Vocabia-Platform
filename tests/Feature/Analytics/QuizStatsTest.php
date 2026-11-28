<?php

use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

// PRD §7 Studio stats page: totals (runs, unique players, pass rate); per question
// (correct rate, most-picked wrong option, average answer time, timeout / wrong /
// focus-lost split); per player (name, attempts, best, first pass date; guests as one
// row); casual labelled self-reported. Counted runs: finished (owner decision M6 #4), no
// test runs (Q1), not the creator's own (Q2).

/**
 * A run as the game engine would leave it, with answer rows.
 *
 * @param  list<array{0: Question, 1: int|null, 2: FailureReason|null, 3: int}>  $answers
 */
function analyticsRun(Quiz $quiz, array $attributes = [], array $answers = []): QuizRun
{
    $run = new QuizRun;
    $run->forceFill([
        'quiz_id' => $quiz->id,
        'user_id' => null,
        'guest_token' => null,
        'mode' => $quiz->mode,
        'is_test_run' => false,
        'question_order' => $quiz->questions->pluck('id')->all(),
        'status' => RunStatus::Failed,
        'reached' => 0,
        'started_at' => now(),
        'finished_at' => now(),
        ...$attributes,
    ])->save();

    foreach ($answers as [$question, $chosen, $failure, $ms]) {
        $run->answers()->create([
            'question_id' => $question->id,
            'chosen_option_index' => $chosen,
            'is_correct' => $failure === null,
            'failure_reason' => $failure,
            'time_ms' => $ms,
        ]);
    }

    return $run;
}

function statsPage(Quiz $quiz): array
{
    $props = [];
    test()->actingAs($quiz->creator)->get("/studio/quizzes/{$quiz->id}/stats")
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $page->component('analytics/QuizStats');
            $props = $page->toArray()['props'];
        });

    return $props;
}

it('is for the quiz’s creator only', function () {
    $quiz = Quiz::factory()->published()->create();

    $this->get("/studio/quizzes/{$quiz->id}/stats")->assertRedirect(route('auth.google.redirect'));
    $this->actingAs(User::factory()->create())->get("/studio/quizzes/{$quiz->id}/stats")->assertForbidden();
    $this->actingAs($quiz->creator)->get("/studio/quizzes/{$quiz->id}/stats")->assertOk();
});

// PRD §5: creator analytics stay available after unpublishing. Drafts only have test
// runs, which never count (Q1): no stats page.
it('stays available after unpublishing and does not exist for drafts', function () {
    $unpublished = Quiz::factory()->unpublished()->create();
    $draft = Quiz::factory()->withQuestions()->create();

    $this->actingAs($unpublished->creator)->get("/studio/quizzes/{$unpublished->id}/stats")->assertOk();
    $this->actingAs($draft->creator)->get("/studio/quizzes/{$draft->id}/stats")->assertNotFound();
});

it('counts only finished runs by other players in the totals', function () {
    $quiz = Quiz::factory()->published()->create();
    [$ana, $ben] = User::factory()->count(2)->create();

    analyticsRun($quiz, ['user_id' => $ana->id, 'status' => RunStatus::Passed, 'reached' => 5]);
    analyticsRun($quiz, ['user_id' => $ana->id, 'reached' => 2]);
    analyticsRun($quiz, ['user_id' => $ben->id]);
    analyticsRun($quiz, ['guest_token' => str_repeat('g', 40), 'reached' => 1]);
    analyticsRun($quiz, ['guest_token' => str_repeat('g', 40), 'status' => RunStatus::Passed, 'reached' => 5]);
    analyticsRun($quiz, ['guest_token' => str_repeat('h', 40), 'status' => RunStatus::Passed, 'reached' => 5]);
    // Not counted: the creator's own run (Q2), a test run (Q1), in progress, abandoned.
    analyticsRun($quiz, ['user_id' => $quiz->user_id, 'status' => RunStatus::Passed, 'reached' => 5]);
    analyticsRun($quiz, ['user_id' => $ben->id, 'is_test_run' => true, 'status' => RunStatus::Passed]);
    analyticsRun($quiz, ['user_id' => $ben->id, 'status' => RunStatus::InProgress, 'finished_at' => null]);
    analyticsRun($quiz, ['user_id' => $ben->id, 'status' => RunStatus::Abandoned]);

    expect(statsPage($quiz)['totals'])->toBe(['runs' => 6, 'unique_players' => 4, 'pass_rate' => 0.5]);
});

it('shows per-question correct rate, top wrong option, average time and failure split', function () {
    $quiz = Quiz::factory()->published()->create();
    [$first, $second] = $quiz->questions->all();
    $player = ['user_id' => User::factory()->create()->id];

    analyticsRun($quiz, $player, [[$first, $first->correct_option_index, null, 1000]]);
    $wrong = fn (int $index) => ($first->correct_option_index + $index) % 4;
    analyticsRun($quiz, $player, [[$first, $wrong(1), FailureReason::WrongAnswer, 3000]]);
    analyticsRun($quiz, $player, [[$first, $wrong(1), FailureReason::WrongAnswer, 2000]]);
    analyticsRun($quiz, $player, [[$first, $wrong(2), FailureReason::WrongAnswer, 1000]]);
    analyticsRun($quiz, $player, [[$first, null, FailureReason::Timeout, 5000]]);
    analyticsRun($quiz, $player, [[$first, null, FailureReason::FocusLost, 1500]]);
    // Not counted: the creator's run (Q2), a test run (Q1), abandoned and in-progress
    // runs (owner decision M6 #4).
    analyticsRun($quiz, ['user_id' => $quiz->user_id], [[$first, $wrong(3), FailureReason::WrongAnswer, 100]]);
    analyticsRun($quiz, [...$player, 'is_test_run' => true], [[$first, $wrong(3), FailureReason::WrongAnswer, 100]]);
    analyticsRun($quiz, [...$player, 'status' => RunStatus::Abandoned], [[$first, $first->correct_option_index, null, 100]]);
    analyticsRun($quiz, [...$player, 'status' => RunStatus::InProgress, 'finished_at' => null], [[$first, $first->correct_option_index, null, 100]]);

    $questions = statsPage($quiz)['questions'];

    expect($questions)->toHaveCount(5)
        ->and($questions[0])->toBe([
            'id' => $first->id,
            'prompt' => $first->prompt,
            'answers' => 6,
            'correct_rate' => 1 / 6,
            'most_picked_wrong' => ['text' => $first->options[$wrong(1)], 'picks' => 2],
            // Owner decision M6 #5: only answers that picked an option.
            'average_ms' => 1750,
            'failures' => ['timeout' => 1, 'wrong_answer' => 3, 'focus_lost' => 1],
        ])
        ->and($questions[1])->toMatchArray([
            'id' => $second->id, 'answers' => 0, 'correct_rate' => null,
            'most_picked_wrong' => null, 'average_ms' => null,
            'failures' => ['timeout' => 0, 'wrong_answer' => 0, 'focus_lost' => 0],
        ]);
});

// Casual: an answer past the limit is a timeout (Q4) although it names an option; it
// must not count in the average answer time (owner decision M6 #5).
it('keeps late casual answers out of the average answer time', function () {
    $quiz = Quiz::factory()->published()->casual()->create(['seconds_per_question' => 5]);
    $first = $quiz->questions->first();
    $player = ['user_id' => User::factory()->create()->id];
    analyticsRun($quiz, $player, [[$first, $first->correct_option_index, null, 2000]]);
    analyticsRun($quiz, $player, [[$first, $first->correct_option_index, FailureReason::Timeout, 9000]]);

    expect(statsPage($quiz)['questions'][0])->toMatchArray([
        'answers' => 2, 'average_ms' => 2000,
        'failures' => ['timeout' => 1, 'wrong_answer' => 0, 'focus_lost' => 0],
    ]);
});

it('shows the most-picked wrong option with ties going to the lower option', function () {
    $quiz = Quiz::factory()->published()->create();
    $first = $quiz->questions->first();
    [$low, $high] = array_values(array_diff([0, 1, 2, 3], [$first->correct_option_index]));
    $player = ['user_id' => User::factory()->create()->id];
    analyticsRun($quiz, $player, [[$first, $high, FailureReason::WrongAnswer, 1000]]);
    analyticsRun($quiz, $player, [[$first, $low, FailureReason::WrongAnswer, 1000]]);

    expect(statsPage($quiz)['questions'][0]['most_picked_wrong'])
        ->toBe(['text' => $first->options[$low], 'picks' => 1]);
});

it('lists players by best result with guests as one row, without emails', function () {
    Carbon::setTestNow('2026-12-01 10:00:00');
    $quiz = Quiz::factory()->published()->create();
    $ana = User::factory()->create(['name' => 'Ana']);
    $ben = User::factory()->create(['name' => 'Ben']);

    analyticsRun($quiz, ['user_id' => $ben->id, 'reached' => 3]);
    analyticsRun($quiz, ['user_id' => $ana->id, 'reached' => 1]);
    analyticsRun($quiz, ['user_id' => $ana->id, 'status' => RunStatus::Passed, 'reached' => 5, 'finished_at' => '2026-11-20 08:00:00']);
    analyticsRun($quiz, ['user_id' => $ana->id, 'status' => RunStatus::Passed, 'reached' => 5, 'finished_at' => '2026-11-25 08:00:00']);
    analyticsRun($quiz, ['guest_token' => str_repeat('g', 40), 'reached' => 2]);
    analyticsRun($quiz, ['guest_token' => str_repeat('h', 40), 'status' => RunStatus::Passed, 'reached' => 5, 'finished_at' => '2026-11-22 08:00:00']);
    // Q2: the creator never appears among the players.
    analyticsRun($quiz, ['user_id' => $quiz->user_id, 'status' => RunStatus::Passed, 'reached' => 5]);

    $props = statsPage($quiz);

    expect($props['players'])->toHaveCount(2)
        ->and($props['players'][0])->toBe([
            'id' => $ana->id, 'name' => 'Ana', 'avatar_url' => $ana->avatar_url,
            'attempts' => 3, 'best' => 5,
            'first_passed_at' => Carbon::parse('2026-11-20 08:00:00')->toIso8601String(),
        ])
        ->and($props['players'][1])->toMatchArray(['name' => 'Ben', 'attempts' => 1, 'best' => 3, 'first_passed_at' => null])
        ->and($props['guests'])->toBe([
            'attempts' => 2, 'best' => 5,
            'first_passed_at' => Carbon::parse('2026-11-22 08:00:00')->toIso8601String(),
        ]);

    $html = $this->actingAs($quiz->creator)->get("/studio/quizzes/{$quiz->id}/stats")->getContent();
    expect($html)->not->toContain(e($ana->email))->not->toContain(e($ben->email));
});

// Owner decision M6 #6: best result first, then more attempts.
it('orders players with the same best result by attempts', function () {
    $quiz = Quiz::factory()->published()->create();
    $once = User::factory()->create(['name' => 'Once']);
    $twice = User::factory()->create(['name' => 'Twice']);
    analyticsRun($quiz, ['user_id' => $once->id, 'reached' => 3]);
    analyticsRun($quiz, ['user_id' => $twice->id, 'reached' => 3]);
    analyticsRun($quiz, ['user_id' => $twice->id, 'reached' => 1]);

    expect(array_column(statsPage($quiz)['players'], 'name'))->toBe(['Twice', 'Once']);
});

// Owner decision M6 #6: 20 players per page.
it('pages the player list 20 at a time', function () {
    $quiz = Quiz::factory()->published()->create();
    foreach (User::factory()->count(21)->create() as $i => $user) {
        analyticsRun($quiz, ['user_id' => $user->id, 'reached' => $i % 5]);
    }

    expect(statsPage($quiz)['players'])->toHaveCount(20)
        ->and(statsPage($quiz)['players_pagination'])->toBe(['current_page' => 1, 'last_page' => 2, 'total' => 21]);

    $this->get("/studio/quizzes/{$quiz->id}/stats?players=2")
        ->assertInertia(fn (Assert $page) => $page->has('players', 1));
    $this->get("/studio/quizzes/{$quiz->id}/stats?players=9")
        ->assertRedirect("/studio/quizzes/{$quiz->id}/stats?players=2");
});

it('labels casual quizzes as self-reported', function (bool $casual) {
    $factory = Quiz::factory()->published();
    $quiz = ($casual ? $factory->casual() : $factory)->create();

    expect(statsPage($quiz)['quiz']['self_reported'])->toBe($casual);
})->with(['casual' => true, 'strict' => false]);

it('shows no players and no guests row before anyone has played', function () {
    $quiz = Quiz::factory()->published()->create();

    $props = statsPage($quiz);
    expect($props['totals'])->toBe(['runs' => 0, 'unique_players' => 0, 'pass_rate' => null])
        ->and($props['players'])->toBe([])
        ->and($props['guests'])->toBeNull();
});

// End to end: a real casual run shows up in the creator's stats.
it('reflects a run played through the game endpoints', function () {
    $quiz = casualQuiz();
    $player = User::factory()->create();
    $this->actingAs($player);
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $this->postJson("/runs/{$runId}/submit", ['answers' => correctCasualLog($runId, timeMs: 2000)])->assertOk();

    $props = statsPage($quiz);
    // Props come back through JSON, where 1.0 is written as 1: compare loosely here.
    expect($props['totals'])->toEqual(['runs' => 1, 'unique_players' => 1, 'pass_rate' => 1.0])
        ->and(collect($props['questions'])->pluck('correct_rate')->unique()->all())->toEqual([1.0])
        ->and($props['questions'][0]['average_ms'])->toBe(2000)
        ->and($props['players'][0]['name'])->toBe($player->name);
});

// The SQL (CASE, COUNT(DISTINCT), AVG, MIN over timestamps) on PostgreSQL too.
it('computes the same stats on PostgreSQL', function () {
    $quiz = Quiz::factory()->published()->create();
    $first = $quiz->questions->first();
    $user = User::factory()->create();
    analyticsRun($quiz, ['user_id' => $user->id, 'status' => RunStatus::Passed, 'reached' => 5, 'finished_at' => '2026-11-20 08:00:00.123'],
        [[$first, $first->correct_option_index, null, 1200]]);
    analyticsRun($quiz, ['guest_token' => str_repeat('g', 40)], [[$first, null, FailureReason::Timeout, 5000]]);

    $props = statsPage($quiz);
    expect($props['totals'])->toBe(['runs' => 2, 'unique_players' => 2, 'pass_rate' => 0.5])
        ->and($props['questions'][0]['correct_rate'])->toBe(0.5)
        ->and($props['questions'][0]['average_ms'])->toBe(1200)
        ->and($props['players'][0]['first_passed_at'])->toStartWith('2026-11-20T08:00:00');
})->group('pgsql');
