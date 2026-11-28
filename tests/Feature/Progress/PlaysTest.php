<?php

use App\Modules\Identity\Models\User;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Progress\Support\PlayHistory;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// PRD §7 My plays (GET /plays, signed-in) and the sidebar's recent plays; Q8 pagination.

/** A published quiz without questions: enough for history lists (and fast). */
function bareQuiz(string $title): Quiz
{
    return Quiz::factory()->create(['title' => $title, 'status' => QuizStatus::Published, 'published_at' => now()]);
}

/** A stat row as the end-of-run bookkeeping would leave it. */
function playStat(User $user, Quiz $quiz, array $attributes = []): QuizUserStat
{
    $stat = new QuizUserStat;
    $stat->forceFill([
        'user_id' => $user->id,
        'quiz_id' => $quiz->id,
        'attempts' => 1,
        'best_reached' => 0,
        'passed' => false,
        'last_played_at' => now(),
        ...$attributes,
    ])->save();

    return $stat;
}

it('requires sign-in', function () {
    $this->get('/plays')->assertRedirect(route('auth.google.redirect'));
});

it('lists the user’s plays, most recent first, with their details', function () {
    Carbon::setTestNow('2026-12-01 12:00:00');
    $player = User::factory()->create();
    $older = Quiz::factory()->published()->create(['title' => 'Older']);
    $newer = Quiz::factory()->published()->create(['title' => 'Newer']);
    playStat($player, $older, ['attempts' => 4, 'best_reached' => 5, 'passed' => true,
        'first_passed_at' => '2026-11-20 09:00:00', 'last_played_at' => '2026-11-25 10:00:00']);
    playStat($player, $newer, ['attempts' => 2, 'best_reached' => 3, 'last_played_at' => '2026-11-30 10:00:00']);
    playStat(User::factory()->create(), $older); // someone else's

    $this->actingAs($player)->get('/plays')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('progress/Plays')
            ->has('plays', 2)
            ->where('plays.0', [
                'ulid' => $newer->ulid, 'title' => 'Newer', 'availability' => 'available',
                'passed' => false, 'attempts' => 2, 'best_reached' => 3, 'question_count' => 5,
                'first_passed_at' => null,
            ])
            ->where('plays.1.title', 'Older')
            ->where('plays.1.passed', true)
            ->where('plays.1.first_passed_at', Carbon::parse('2026-11-20 09:00:00')->toIso8601String())
            ->where('pagination', ['current_page' => 1, 'last_page' => 1, 'total' => 2]));
});

// PRD §5/§7: unpublished quizzes show as "Unavailable". Owner decision M4 #1: their
// creator, who can still play them, sees "Unpublished".
it('marks unpublished quizzes unavailable, except for their creator', function () {
    $quiz = Quiz::factory()->unpublished()->create();
    $player = User::factory()->create();
    playStat($player, $quiz, ['attempts' => 3, 'best_reached' => 2]);
    playStat($quiz->creator, $quiz);

    $this->actingAs($player)->get('/plays')->assertInertia(fn (Assert $page) => $page
        ->where('plays.0.availability', 'unavailable')
        ->where('plays.0.attempts', 3)
        ->where('plays.0.best_reached', 2));

    $this->actingAs($quiz->creator)->get('/plays')->assertInertia(fn (Assert $page) => $page
        ->where('plays.0.availability', 'unpublished'));
});

// Q8: 20 per page, numbered pagination.
it('paginates 20 plays per page', function () {
    $player = User::factory()->create();
    foreach (range(1, 21) as $i) {
        playStat($player, bareQuiz("Quiz {$i}"),
            ['last_played_at' => now()->subMinutes($i)]);
    }

    $this->actingAs($player)->get('/plays')->assertInertia(fn (Assert $page) => $page
        ->has('plays', 20)
        ->where('pagination', ['current_page' => 1, 'last_page' => 2, 'total' => 21]));

    $this->get('/plays?page=2')->assertInertia(fn (Assert $page) => $page
        ->has('plays', 1)
        ->where('plays.0.title', 'Quiz 21')
        ->where('pagination.current_page', 2));
});

it('sends a page past the end to the last page', function () {
    $player = User::factory()->create();
    foreach (range(1, 21) as $i) {
        playStat($player, bareQuiz("Quiz {$i}"));
    }

    $this->actingAs($player)->get('/plays?page=99')->assertRedirect('/plays?page=2');
});

// PRD §7 layout: signed-in users see their 5 most recently attempted quizzes.
it('shares the 5 most recent plays for the sidebar', function () {
    $player = User::factory()->create();
    foreach (range(1, 6) as $i) {
        playStat($player, bareQuiz("Quiz {$i}"),
            ['last_played_at' => now()->subMinutes($i), 'passed' => $i === 1]);
    }

    $this->actingAs($player)->get('/studio')->assertInertia(fn (Assert $page) => $page
        ->has('recent_plays', 5)
        ->where('recent_plays.0', [
            'ulid' => QuizUserStat::query()->orderByDesc('last_played_at')->first()->quiz->ulid,
            'title' => 'Quiz 1', 'passed' => true, 'availability' => 'available',
        ])
        ->where('recent_plays.4.title', 'Quiz 5'));
});

// The sidebar runs on every signed-in page: a fixed, small number of queries.
it('loads the sidebar with two queries however many plays there are', function () {
    $player = User::factory()->create();
    foreach (range(1, 8) as $i) {
        playStat($player, bareQuiz("Quiz {$i}"), ['last_played_at' => now()->subMinutes($i)]);
    }

    DB::enableQueryLog();
    $plays = PlayHistory::recent($player);

    expect($plays)->toHaveCount(5)
        ->and(DB::getQueryLog())->toHaveCount(2);
});

it('labels unpublished quizzes in the sidebar as in My plays', function () {
    $quiz = Quiz::factory()->unpublished()->create(['title' => 'Gone']);
    $player = User::factory()->create();
    playStat($player, $quiz);
    playStat($quiz->creator, $quiz);

    $this->actingAs($player)->get('/plays')->assertInertia(fn (Assert $page) => $page
        ->where('recent_plays.0.availability', 'unavailable'));
    $this->actingAs($quiz->creator)->get('/plays')->assertInertia(fn (Assert $page) => $page
        ->where('recent_plays.0.availability', 'unpublished'));
});

// Q2: the creator's runs on their own published quiz appear in their My plays.
it('shows the creator’s own runs in their My plays', function () {
    $quiz = casualQuiz(['title' => 'My own quiz']);
    $this->actingAs($quiz->creator);

    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $this->postJson("/runs/{$runId}/submit", ['answers' => correctCasualLog($runId)])->assertOk();

    $this->get('/plays')->assertInertia(fn (Assert $page) => $page
        ->where('plays.0.title', 'My own quiz')
        ->where('plays.0.availability', 'available'));
    expect($quiz->fresh()->runs_count)->toBe(0); // still out of the public counters
});

// PRD §3 / §13: guest history is not carried over at sign-up.
it('does not carry a guest’s runs over when they sign in', function () {
    $quiz = casualQuiz();
    $this->withCredentials()->withCookie('guest_token', str_repeat('g', 40));
    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $this->postJson("/runs/{$runId}/submit", ['answers' => correctCasualLog($runId)])->assertOk();

    $this->actingAs(User::factory()->create());

    $this->get('/plays')->assertInertia(fn (Assert $page) => $page
        ->has('plays', 0)
        ->where('recent_plays', []));
    $this->get("/q/{$quiz->ulid}")->assertInertia(fn (Assert $page) => $page->where('your_stats', null));
});

it('shares no recent plays with guests', function () {
    $quiz = Quiz::factory()->published()->create();

    $this->get("/q/{$quiz->ulid}")->assertInertia(fn (Assert $page) => $page->where('recent_plays', null));
});

// End to end: a finished run appears in My plays (PRD §6 bookkeeping → §7).
it('shows a finished run in My plays', function () {
    $player = User::factory()->create();
    $quiz = casualQuiz(['title' => 'Played quiz']);
    $this->actingAs($player);

    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $this->postJson("/runs/{$runId}/submit", ['answers' => correctCasualLog($runId)])->assertOk();

    $this->get('/plays')->assertInertia(fn (Assert $page) => $page
        ->where('plays.0.title', 'Played quiz')
        ->where('plays.0.passed', true)
        ->where('plays.0.best_reached', 5));
});
