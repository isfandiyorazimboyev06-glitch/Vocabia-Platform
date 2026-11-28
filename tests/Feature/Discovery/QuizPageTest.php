<?php

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use Inertia\Testing\AssertableInertia as Assert;

// PRD §7 quiz page: GET /q/{ulid}, the share link. PRD §10: drafts and unpublished
// quizzes are visible only to their creator. The play screen runs on this page.

it('shows a published quiz to guests with its details', function () {
    $creator = User::factory()->create(['name' => 'Ana Creator', 'avatar_url' => 'https://example.test/a.png']);
    $quiz = strictQuiz(['user_id' => $creator->id, 'title' => 'Colours', 'description' => 'Basic colours']);

    $this->get("/q/{$quiz->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('discovery/QuizPage')
            ->where('quiz', [
                'ulid' => $quiz->ulid,
                'title' => 'Colours',
                'description' => 'Basic colours',
                'mode' => 'strict',
                'status' => 'published',
                'seconds_per_question' => 5,
                'question_count' => 5,
                'plays' => 0,
                'upvotes' => 0,
                'creator' => ['name' => 'Ana Creator', 'avatar_url' => 'https://example.test/a.png'],
            ])
            ->where('is_creator', false)
            ->where('general_stats', null)
            ->where('your_stats', null));
});

// PRD §6: questions are never sent ahead of time; PRD §3: emails are private.
it('sends no question, answer or email data', function () {
    $quiz = strictQuiz();
    $question = $quiz->questions()->first();

    $html = $this->get("/q/{$quiz->ulid}")->assertOk()->getContent();

    expect($html)->not->toContain(e($question->prompt))
        ->not->toContain('correct_option_index')
        ->not->toContain('answer_hash')
        ->not->toContain(e($quiz->creator->email));
});

it('opens an unlisted quiz by its link', function () {
    $quiz = strictQuiz(['is_listed' => false]);

    $this->get("/q/{$quiz->ulid}")->assertOk();
});

// PRD §10: drafts exist only for their creator.
it('hides drafts from everyone but the creator', function () {
    $quiz = Quiz::factory()->withQuestions()->create();

    $this->get("/q/{$quiz->ulid}")->assertNotFound();
    $this->actingAs(User::factory()->create())->get("/q/{$quiz->ulid}")->assertNotFound();

    $this->actingAs($quiz->creator)->get("/q/{$quiz->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('discovery/QuizPage')
            ->where('is_creator', true)
            ->where('quiz.status', 'draft'));
});

// PRD §5 unpublishing effects: "This quiz is no longer available" to everyone except
// the creator, without the quiz's details.
it('shows an unpublished quiz as no longer available to everyone but the creator', function () {
    $quiz = Quiz::factory()->unpublished()->create(['title' => 'Old colours quiz']);

    foreach ([null, User::factory()->create()] as $viewer) {
        if ($viewer !== null) {
            $this->actingAs($viewer);
        }

        $response = $this->get("/q/{$quiz->ulid}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('discovery/QuizUnavailable')
                ->missing('quiz'));
        expect($response->getContent())->not->toContain('Old colours quiz');
    }

    $this->actingAs($quiz->creator)->get("/q/{$quiz->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('discovery/QuizPage')
            ->where('is_creator', true)
            ->where('quiz.status', 'unpublished'));
});

// PRD §10: public routes bind by ULID; the numeric id isn't a valid link.
it('does not open a quiz by its numeric id', function () {
    $quiz = strictQuiz();

    $this->get("/q/{$quiz->id}")->assertNotFound();
});

// PRD §7: general stats below 10 counted runs show "Not enough plays yet".
it('shows general stats only from 10 counted runs', function (int $runs, ?array $expected) {
    $quiz = strictQuiz();
    $quiz->forceFill(['runs_count' => $runs, 'passes_count' => 4, 'reached_sum' => 37])->save();

    $this->get("/q/{$quiz->ulid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('general_stats', $expected)
            ->where('quiz.plays', $runs));
})->with([
    '9 runs' => [9, null],
    '10 runs' => [10, ['pass_rate' => 0.4, 'average_reached' => 3.7]],
]);

// PRD §7 "Your stats (signed-in)", written by the end-of-run bookkeeping (PRD §6).
it('shows the signed-in player’s own stats after a run', function () {
    $player = User::factory()->create();
    $quiz = casualQuiz();
    $this->actingAs($player);

    $this->get("/q/{$quiz->ulid}")->assertInertia(fn (Assert $page) => $page->where('your_stats', null));

    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');
    $this->postJson("/runs/{$runId}/submit", ['answers' => correctCasualLog($runId)])->assertOk();

    $this->get("/q/{$quiz->ulid}")->assertInertia(fn (Assert $page) => $page
        ->where('your_stats', ['attempts' => 1, 'best_reached' => 5, 'passed' => true])
        ->where('quiz.plays', 1));
});

// Creator Studio links to the quiz page ("Test play" for drafts, "Open" otherwise).
it('gives the Studio each quiz’s public ULID', function () {
    $quiz = Quiz::factory()->withQuestions()->create();

    $this->actingAs($quiz->creator)->get('/studio')
        ->assertInertia(fn (Assert $page) => $page->where('quizzes.0.ulid', $quiz->ulid));
});
