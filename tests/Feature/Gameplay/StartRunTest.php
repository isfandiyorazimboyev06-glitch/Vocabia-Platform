<?php

use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

// PRD §5/§10: published quizzes (listed or unlisted) are playable by everyone, guests too.
it('lets anyone start a published quiz, listed or unlisted', function (bool $listed, bool $signedIn) {
    $quiz = Quiz::factory()->published(listed: $listed)->create();
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }

    $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated();

    expect(QuizRun::query()->sole()->status)->toBe(RunStatus::InProgress);
})->with([
    'listed, guest' => [true, false],
    'unlisted, guest' => [false, false],
    'listed, signed in' => [true, true],
    'unlisted, signed in' => [false, true],
]);

// PRD §10: drafts and unpublished quizzes are playable only by their creator.
it('hides drafts and unpublished quizzes from everyone but the creator', function (string $state) {
    $quiz = $state === 'draft' ? Quiz::factory()->withQuestions()->create() : Quiz::factory()->unpublished()->create();

    $this->postJson("/q/{$quiz->ulid}/runs")->assertNotFound();
    $this->actingAs(User::factory()->create())->postJson("/q/{$quiz->ulid}/runs")->assertNotFound();
    $this->actingAs($quiz->creator)->postJson("/q/{$quiz->ulid}/runs")->assertCreated();
})->with(['draft', 'unpublished']);

// Q1: a draft's run is a test run; the creator's runs on non-drafts are not.
it('marks creator runs on drafts (only) as test runs', function () {
    $draft = Quiz::factory()->withQuestions()->create();
    $unpublished = Quiz::factory()->for($draft->creator, 'creator')->unpublished()->create();
    $this->actingAs($draft->creator);

    expect($this->postJson("/q/{$draft->ulid}/runs")->json('is_test_run'))->toBeTrue()
        ->and($this->postJson("/q/{$unpublished->ulid}/runs")->json('is_test_run'))->toBeFalse();
});

// CLAUDE.md: public routes bind quizzes by ULID; the numeric id must not work.
it('does not accept the numeric quiz id in the public URL', function () {
    $quiz = strictQuiz();

    $this->postJson("/q/{$quiz->id}/runs")->assertNotFound();
});

// PRD §6 start (strict): only the first question, options in display order, no answer data.
it('starts a strict run with only the first question and no answer data', function () {
    $quiz = strictQuiz();

    $response = $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated();

    $run = QuizRun::query()->sole();
    $first = currentQuestion($run->id);
    $response->assertExactJson([
        'run' => $run->id,
        'mode' => 'strict',
        'seconds_per_question' => 5,
        'total' => 5,
        'is_test_run' => false,
        'question' => [
            'number' => 1,
            'total' => 5,
            'prompt' => $first->prompt,
            'options' => array_map(fn ($i) => $first->options[$i], $run->option_orders[$first->id]),
        ],
    ]);
    expect($response->getContent())->not->toContain('correct')
        ->and($response->getContent())->not->toContain('answer_hash')
        ->and($run->current_issued_at)->not->toBeNull()
        ->and($run->salt)->toBeNull();
});

it('stores a shuffled question order and option order per question', function () {
    $quiz = strictQuiz();

    $this->postJson("/q/{$quiz->ulid}/runs");

    $run = QuizRun::query()->sole();
    expect($run->question_order)->toEqualCanonicalizing($quiz->questions->pluck('id')->all());
    foreach ($run->question_order as $id) {
        expect($run->option_orders[$id])->toEqualCanonicalizing([0, 1, 2, 3]);
    }
});

// PRD §6 start (casual): all questions, original option order, answer_hash per question.
it('starts a casual run with all questions and salted answer hashes', function () {
    $quiz = casualQuiz();

    $json = $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated()->json();

    $run = QuizRun::query()->sole();
    expect($json['mode'])->toBe('casual')
        ->and($json['salt'])->toBe($run->salt)
        ->and($json['questions'])->toHaveCount(5)
        ->and($json)->not->toHaveKey('question');
    foreach ($json['questions'] as $item) {
        $question = $quiz->questions->firstWhere('id', $item['id']);
        expect($item['options'])->toBe($question->options)
            ->and($item)->not->toHaveKey('correct_option_index')
            ->and($item['answer_hash'])->toBe(hash('sha256', $run->salt.':'.$question->id.':'.$question->options[$question->correct_option_index]));
    }
});

// PRD §11 / Q11: 30 run starts per minute per user, or per guest token + IP.
it('rate-limits run starts to 30 per minute', function (bool $signedIn) {
    $quiz = casualQuiz();
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    } else {
        $this->withCredentials()->withCookie('guest_token', str_repeat('g', 40));
    }

    foreach (range(1, 30) as $ignored) {
        $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated();
    }

    $this->postJson("/q/{$quiz->ulid}/runs")->assertTooManyRequests();
})->with(['signed in' => true, 'guest' => false]);

it('records guests by their guest token and users by their id', function () {
    $quiz = strictQuiz();
    $user = User::factory()->create();

    $this->withCredentials()->withCookie('guest_token', str_repeat('g', 40))->postJson("/q/{$quiz->ulid}/runs");
    $this->defaultCookies = [];
    $this->actingAs($user)->postJson("/q/{$quiz->ulid}/runs");

    $guestRun = QuizRun::query()->whereNull('user_id')->sole();
    $userRun = QuizRun::query()->whereNotNull('user_id')->sole();
    expect([$guestRun->guest_token, $guestRun->user_id])->toBe([str_repeat('g', 40), null])
        ->and([$userRun->guest_token, $userRun->user_id])->toBe([null, $user->id]);
});

// Q11: guests are limited per guest token + IP, so guests sharing an IP don't share a limit.
it('gives each guest on the same IP their own run-start limit', function () {
    $quiz = casualQuiz();

    $this->withCredentials()->withCookie('guest_token', str_repeat('a', 40));
    foreach (range(1, 30) as $ignored) {
        $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated();
    }
    $this->postJson("/q/{$quiz->ulid}/runs")->assertTooManyRequests();

    $this->withCookie('guest_token', str_repeat('b', 40));
    $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated();
});

// Owner decision M3a #3: a client that never sends the cookie gets a new guest token, and
// so a new per-token bucket, on every request. A per-IP limit backs that up.
it('limits guest run starts per IP even when the guest token keeps changing', function () {
    expect(config('gameplay.guest_run_starts_per_minute_per_ip'))->toBe(600);
    config(['gameplay.guest_run_starts_per_minute_per_ip' => 3]);
    $quiz = casualQuiz();

    foreach (range(1, 3) as $ignored) {
        $this->defaultCookies = []; // cookie dropped: a fresh token every time
        $this->postJson("/q/{$quiz->ulid}/runs")->assertCreated();
    }
    $this->defaultCookies = [];
    $this->postJson("/q/{$quiz->ulid}/runs")->assertTooManyRequests();

    // Another IP and signed-in users have their own limits.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->postJson("/q/{$quiz->ulid}/runs")->assertCreated();
    $this->withServerVariables([])->actingAs(User::factory()->create())
        ->postJson("/q/{$quiz->ulid}/runs")->assertCreated();
});

// PRD §6 step 2 (one open run per player): while the same player's earlier start still
// holds their start lock, a second start waits, then gives up with a 409 and creates
// nothing. (The real race is in tests/Concurrency/ConcurrentStartTest.php.)
it('refuses a start while the same player\'s previous start is still running', function () {
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true); // the 5 s wait passes instantly
    $quiz = casualQuiz();
    $user = User::factory()->create();
    Cache::lock("run-start:{$quiz->id}:user:{$user->id}", 10)->get();

    $this->actingAs($user)->postJson("/q/{$quiz->ulid}/runs")
        ->assertConflict()
        ->assertJson(['message' => 'Another start of this quiz is still in progress. Try again.']);
    expect(QuizRun::query()->count())->toBe(0);

    // Another player isn't affected.
    $this->actingAs(User::factory()->create())->postJson("/q/{$quiz->ulid}/runs")->assertCreated();
});
