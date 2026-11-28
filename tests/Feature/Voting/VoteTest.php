<?php

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Voting\Models\QuizVote;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

// PRD §9 voting: signed-in users only, published + listed quizzes, not your own quiz,
// playing not required. POST /q/{quiz:ulid}/vote toggles; upvotes_count changes in the
// same transaction. Q7: on an unlisted quiz an existing vote can be removed, not added.

function vote(Quiz $quiz): TestResponse
{
    return test()->from("/q/{$quiz->ulid}")->post("/q/{$quiz->ulid}/vote");
}

it('toggles a vote on and off and keeps the count in step', function () {
    $quiz = Quiz::factory()->published()->create();
    $voter = User::factory()->create();
    $this->actingAs($voter);

    vote($quiz)->assertRedirect("/q/{$quiz->ulid}")->assertSessionHasNoErrors();
    expect($quiz->fresh()->upvotes_count)->toBe(1)
        ->and(QuizVote::query()->where(['user_id' => $voter->id, 'quiz_id' => $quiz->id])->exists())->toBeTrue();

    vote($quiz)->assertSessionHasNoErrors();
    expect($quiz->fresh()->upvotes_count)->toBe(0)
        ->and(QuizVote::query()->count())->toBe(0);
});

it('counts votes from different users without playing the quiz first', function () {
    $quiz = Quiz::factory()->published()->create();

    foreach (User::factory()->count(3)->create() as $voter) {
        $this->actingAs($voter);
        vote($quiz)->assertSessionHasNoErrors();
    }

    expect($quiz->fresh()->upvotes_count)->toBe(3);
});

it('does not change the quiz’s updated_at', function () {
    $quiz = Quiz::factory()->published()->create(['updated_at' => '2026-01-01 00:00:00']);
    $this->actingAs(User::factory()->create());

    vote($quiz);

    expect($quiz->fresh()->updated_at->toDateTimeString())->toBe('2026-01-01 00:00:00');
});

it('refuses a vote on your own quiz', function () {
    $quiz = Quiz::factory()->published()->create();
    $this->actingAs($quiz->creator);

    vote($quiz)->assertSessionHasErrors(['vote' => 'You can’t vote on your own quiz.']);
    expect($quiz->fresh()->upvotes_count)->toBe(0);
});

// PRD §3: guests can't vote; clicking prompts Google sign-in, then back to the quiz page.
it('sends guests to Google sign-in and back to the quiz page', function () {
    $quiz = Quiz::factory()->published()->create();

    vote($quiz)->assertRedirect(route('auth.google.redirect'));

    expect(session('url.intended'))->toBe(url("/q/{$quiz->ulid}"))
        ->and(QuizVote::query()->count())->toBe(0);
});

// Q7: on an unlisted quiz an existing vote can be removed; a new one can't be added.
it('lets a vote be removed but not added on an unlisted quiz', function () {
    $quiz = Quiz::factory()->published()->create();
    [$earlier, $newcomer] = User::factory()->count(2)->create();
    $this->actingAs($earlier);
    vote($quiz);
    $quiz->forceFill(['is_listed' => false])->save();

    $this->actingAs($newcomer);
    vote($quiz)->assertSessionHasErrors(['vote' => 'Voting is only open on listed quizzes.']);
    expect($quiz->fresh()->upvotes_count)->toBe(1);

    $this->actingAs($earlier);
    vote($quiz)->assertSessionHasNoErrors();
    expect($quiz->fresh()->upvotes_count)->toBe(0);

    vote($quiz)->assertSessionHasErrors('vote');
    expect($quiz->fresh()->upvotes_count)->toBe(0);
});

it('refuses the creator’s vote on their own quiz before any other rule', function () {
    $quiz = Quiz::factory()->published(listed: false)->create();
    $this->actingAs($quiz->creator);

    vote($quiz)->assertSessionHasErrors(['vote' => 'You can’t vote on your own quiz.']);
});

it('refuses votes on unpublished quizzes', function () {
    $quiz = Quiz::factory()->unpublished()->create();
    $this->actingAs(User::factory()->create());

    vote($quiz)->assertSessionHasErrors(['vote' => 'Voting is closed for this quiz.']);
});

it('404s votes on someone else’s draft', function () {
    $quiz = Quiz::factory()->withQuestions()->create();
    $this->actingAs(User::factory()->create());

    vote($quiz)->assertNotFound();
});

it('does not vote by the numeric quiz id', function () {
    $quiz = Quiz::factory()->published()->create();
    $this->actingAs(User::factory()->create());

    $this->post("/q/{$quiz->id}/vote")->assertNotFound();
});

// PRD §11 / Q11: 30 votes per minute per user.
it('rate-limits votes to 30 per minute per user', function () {
    $quiz = Quiz::factory()->published()->create();
    $this->actingAs(User::factory()->create());

    foreach (range(1, 30) as $ignored) {
        vote($quiz)->assertRedirect();
    }

    vote($quiz)->assertRedirect()->assertSessionHasErrors(['vote' => 'Too many votes. Please wait a minute.']);
    expect($quiz->fresh()->upvotes_count)->toBe(0); // 30 toggles: back to no vote

    $this->actingAs(User::factory()->create());
    vote($quiz)->assertRedirect();
});

// The quiz page shows the button, the count and why voting may be unavailable (Q7).
it('gives the quiz page the vote state', function (Closure $setup, array $expected) {
    $quiz = Quiz::factory()->published()->create();
    $viewer = User::factory()->create();
    $as = $setup($quiz, $viewer);

    if ($as !== null) {
        $this->actingAs($as);
    }

    $this->get("/q/{$quiz->ulid}")->assertInertia(fn (Assert $page) => $page
        ->where('vote', $expected)
        ->where('quiz.upvotes', $quiz->fresh()->upvotes_count));
})->with([
    'guest' => [fn () => null, ['voted' => false, 'can_toggle' => true, 'note' => null]],
    'guest, unlisted' => [function ($quiz) {
        $quiz->forceFill(['is_listed' => false])->save();

        return null;
    }, ['voted' => false, 'can_toggle' => true, 'note' => 'Voting is only open on listed quizzes.']],
    'signed in' => [fn ($quiz, $viewer) => $viewer, ['voted' => false, 'can_toggle' => true, 'note' => null]],
    'voted' => [function ($quiz, $viewer) {
        test()->actingAs($viewer);
        vote($quiz);

        return $viewer;
    }, ['voted' => true, 'can_toggle' => true, 'note' => null]],
    'own quiz' => [fn ($quiz) => $quiz->creator, ['voted' => false, 'can_toggle' => false, 'note' => 'You can’t vote on your own quiz.']],
    'unlisted, not voted' => [function ($quiz, $viewer) {
        $quiz->forceFill(['is_listed' => false])->save();

        return $viewer;
    }, ['voted' => false, 'can_toggle' => false, 'note' => 'Voting is only open on listed quizzes.']],
    'unlisted, voted' => [function ($quiz, $viewer) {
        test()->actingAs($viewer);
        vote($quiz);
        $quiz->forceFill(['is_listed' => false])->save();

        return $viewer;
    }, ['voted' => true, 'can_toggle' => true, 'note' => 'This quiz is unlisted: you can remove your vote but not vote again.']],
]);
