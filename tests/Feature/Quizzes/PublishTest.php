<?php

use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Testing\TestResponse;

function publishQuiz(Quiz $quiz, ?bool $listed = true): TestResponse
{
    return test()->actingAs($quiz->creator)
        ->post("/studio/quizzes/{$quiz->id}/publish", $listed === null ? [] : ['is_listed' => $listed]);
}

// PRD §5: publishing a valid draft, with the Listed / Unlisted choice.
it('publishes a valid draft as listed or unlisted', function (bool $listed) {
    $this->freezeSecond();
    $quiz = Quiz::factory()->withQuestions(5)->create();

    publishQuiz($quiz, $listed)->assertRedirect('/studio')->assertSessionHasNoErrors();

    $quiz->refresh();
    expect($quiz->status)->toBe(QuizStatus::Published)
        ->and($quiz->is_listed)->toBe($listed)
        ->and($quiz->published_at?->equalTo(now()))->toBeTrue();
})->with(['listed' => true, 'unlisted' => false]);

it('accepts up to 15 questions', function () {
    $quiz = Quiz::factory()->withQuestions(15)->create();

    publishQuiz($quiz)->assertSessionHasNoErrors();

    expect($quiz->refresh()->status)->toBe(QuizStatus::Published);
});

it('requires the creator to choose Listed or Unlisted', function () {
    $quiz = Quiz::factory()->withQuestions()->create();

    publishQuiz($quiz, null)->assertSessionHasErrors('is_listed');

    expect($quiz->refresh()->status)->toBe(QuizStatus::Draft);
});

// PRD §5 publish validation: each rule refuses the publish and names the problem.
it('refuses to publish a quiz that is not ready', function (Closure $breakIt, string $errorKey) {
    $quiz = Quiz::factory()->withQuestions(5)->create();
    $breakIt($quiz);

    publishQuiz($quiz)->assertSessionHasErrors($errorKey);

    expect($quiz->refresh()->status)->toBe(QuizStatus::Draft)
        ->and($quiz->published_at)->toBeNull();
})->with([
    'fewer than 5 questions' => [fn (Quiz $q) => $q->questions()->first()->delete(), 'questions'],
    'more than 15 questions' => [fn (Quiz $q) => Question::factory()->count(11)->for($q)->create(), 'questions'],
    'empty prompt' => [fn (Quiz $q) => $q->questions()->first()->update(['prompt' => '   ']), 'questions.0.prompt'],
    'empty option' => [fn (Quiz $q) => $q->questions()->first()->update(['options' => ['a', 'b', ' ', 'd']]), 'questions.0.options'],
    'duplicate options ignoring case and spaces' => [fn (Quiz $q) => $q->questions()->first()->update(['options' => ['Cat', ' cat ', 'dog', 'eel']]), 'questions.0.options'],
    'no correct option' => [fn (Quiz $q) => $q->questions()->first()->update(['correct_option_index' => null]), 'questions.0.correct_option_index'],
    'no mode' => [fn (Quiz $q) => $q->update(['mode' => null]), 'mode'],
    'no timer' => [fn (Quiz $q) => $q->update(['seconds_per_question' => null]), 'seconds_per_question'],
]);

it('reports every problem at once, with question numbers', function () {
    $quiz = Quiz::factory()->withQuestions(5)->create(['mode' => null]);
    $quiz->questions()->orderBy('position')->skip(2)->first()->update(['prompt' => '']);

    publishQuiz($quiz)->assertSessionHasErrors([
        'mode' => 'Choose a mode.',
        'questions.2.prompt' => 'Question 3: enter a prompt.',
    ]);
});

// PRD §5: republishing an unpublished quiz; the choice is made again; published_at = first publish.
it('publishes an unpublished quiz again, keeping the first publish date', function () {
    $quiz = Quiz::factory()->unpublished()->create([
        'is_listed' => true,
        'published_at' => now()->subWeek(),
    ]);
    $firstPublish = $quiz->published_at;

    publishQuiz($quiz, false)->assertSessionHasNoErrors();

    $quiz->refresh();
    expect($quiz->status)->toBe(QuizStatus::Published)
        ->and($quiz->is_listed)->toBeFalse()
        ->and($quiz->published_at?->equalTo($firstPublish))->toBeTrue();
});

it('cannot publish a quiz that is already published', function () {
    $quiz = Quiz::factory()->published()->create();

    publishQuiz($quiz)->assertForbidden();
});

it('keeps the mode and timer the creator chose', function () {
    $quiz = Quiz::factory()->casual()->withQuestions()->create(['seconds_per_question' => 10]);

    publishQuiz($quiz);

    expect($quiz->refresh()->mode)->toBe(QuizMode::Casual)
        ->and($quiz->seconds_per_question)->toBe(10);
});

// PRD §5: the Listed / Unlisted choice is made again when republishing, too.
it('requires the Listed / Unlisted choice when republishing an unpublished quiz', function () {
    $quiz = Quiz::factory()->unpublished()->create();

    publishQuiz($quiz, null)->assertSessionHasErrors('is_listed');

    expect($quiz->refresh()->status)->toBe(QuizStatus::Unpublished);
});
