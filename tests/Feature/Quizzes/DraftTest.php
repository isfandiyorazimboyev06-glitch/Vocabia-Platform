<?php

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Actions\PublishQuiz;
use App\Modules\Quizzes\Actions\SaveDraft;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function draftPayload(array $overrides = [], int $questions = 2): array
{
    return [
        'title' => 'Spanish basics',
        'description' => 'Everyday words',
        'mode' => 'strict',
        'seconds_per_question' => 5,
        'questions' => array_map(fn (int $i) => [
            'prompt' => "Word {$i}",
            'options' => ["a{$i}", "b{$i}", "c{$i}", "d{$i}"],
            'correct_option_index' => 1,
        ], range(1, $questions)),
        ...$overrides,
    ];
}

// PRD §4/§5: creating a draft stores the quiz and its questions in authoring order.
it('creates a draft with its questions in authoring order', function () {
    $creator = User::factory()->create();

    $response = $this->actingAs($creator)->post('/studio/quizzes', draftPayload(questions: 3));

    $quiz = Quiz::query()->sole();
    $response->assertRedirect("/studio/quizzes/{$quiz->id}/edit");
    expect($quiz->creator->is($creator))->toBeTrue()
        ->and($quiz->status)->toBe(QuizStatus::Draft)
        ->and($quiz->published_at)->toBeNull()
        ->and(Str::isUlid($quiz->ulid))->toBeTrue()
        ->and([$quiz->upvotes_count, $quiz->runs_count, $quiz->passes_count, $quiz->reached_sum])->toBe([0, 0, 0, 0])
        ->and($quiz->questions->pluck('prompt')->all())->toBe(['Word 1', 'Word 2', 'Word 3'])
        ->and($quiz->questions->pluck('position')->all())->toBe([0, 1, 2]);
});

// PRD §5: "Draft save validation: length limits only. A draft may be incomplete."
it('saves an incomplete draft', function () {
    $this->actingAs(User::factory()->create())->post('/studio/quizzes', [
        'title' => 'Work in progress',
        'questions' => [['prompt' => '', 'options' => ['', '', '', ''], 'correct_option_index' => null]],
    ])->assertSessionHasNoErrors();

    $quiz = Quiz::query()->sole();
    expect($quiz->mode)->toBeNull()
        ->and($quiz->seconds_per_question)->toBeNull()
        ->and($quiz->questions->sole()->options)->toBe(['', '', '', ''])
        ->and($quiz->questions->sole()->correct_option_index)->toBeNull();
});

// PRD §4 length limits; owner decision M2: at most 15 questions in a draft.
it('enforces the length limits on drafts', function (array $overrides, string $errorKey) {
    $this->actingAs(User::factory()->create())
        ->post('/studio/quizzes', draftPayload($overrides))
        ->assertSessionHasErrors($errorKey);

    expect(Quiz::query()->count())->toBe(0);
})->with([
    'title over 80' => [['title' => str_repeat('t', 81)], 'title'],
    'title missing' => [['title' => ''], 'title'],
    'description over 500' => [['description' => str_repeat('d', 501)], 'description'],
    'prompt over 200' => [['questions' => [['prompt' => str_repeat('p', 201), 'options' => ['a', 'b', 'c', 'd']]]], 'questions.0.prompt'],
    'option over 80' => [['questions' => [['prompt' => 'p', 'options' => [str_repeat('o', 81), 'b', 'c', 'd']]]], 'questions.0.options.0'],
    'not 4 options' => [['questions' => [['prompt' => 'p', 'options' => ['a', 'b', 'c']]]], 'questions.0.options'],
    'timer below 2' => [['seconds_per_question' => 1], 'seconds_per_question'],
    'timer above 10' => [['seconds_per_question' => 11], 'seconds_per_question'],
    'unknown mode' => [['mode' => 'blitz'], 'mode'],
    'correct option out of range' => [['questions' => [['prompt' => 'p', 'options' => ['a', 'b', 'c', 'd'], 'correct_option_index' => 4]]], 'questions.0.correct_option_index'],
    'more than 15 questions' => [['questions' => array_fill(0, 16, ['prompt' => 'p', 'options' => ['a', 'b', 'c', 'd']])], 'questions'],
]);

it('shows a draft in the editor', function () {
    $quiz = Quiz::factory()->withQuestions(2)->create();

    $this->actingAs($quiz->creator)->get("/studio/quizzes/{$quiz->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('quizzes/Edit')
            ->where('quiz.id', $quiz->id)
            ->has('quiz.questions', 2)
            ->has('quiz.questions.0', fn (Assert $q) => $q->hasAll(['id', 'prompt', 'options', 'correct_option_index'])));
});

it('updates a draft: edits, adds and removes questions, keeping existing ids', function () {
    $quiz = Quiz::factory()->withQuestions(3)->create();
    [$first, $second, $third] = $quiz->questions->all();

    $this->actingAs($quiz->creator)->put("/studio/quizzes/{$quiz->id}", draftPayload([
        'title' => 'Renamed',
        'questions' => [
            ['id' => $third->id, 'prompt' => 'Third, now first', 'options' => ['w', 'x', 'y', 'z'], 'correct_option_index' => 0],
            ['id' => $first->id, 'prompt' => 'First, edited', 'options' => ['a', 'b', 'c', 'd'], 'correct_option_index' => 2],
            ['prompt' => 'Brand new', 'options' => ['e', 'f', 'g', 'h'], 'correct_option_index' => 3],
        ],
    ]))->assertRedirect("/studio/quizzes/{$quiz->id}/edit");

    $quiz->refresh();
    expect($quiz->title)->toBe('Renamed')
        ->and($quiz->questions->pluck('prompt')->all())->toBe(['Third, now first', 'First, edited', 'Brand new'])
        ->and($quiz->questions[0]->id)->toBe($third->id)
        ->and($quiz->questions[1]->id)->toBe($first->id)
        ->and(Question::query()->find($second->id))->toBeNull();
});

it('ignores question ids that belong to another quiz', function () {
    $quiz = Quiz::factory()->create();
    $foreign = Question::factory()->create();

    $this->actingAs($quiz->creator)->put("/studio/quizzes/{$quiz->id}", draftPayload([
        'questions' => [['id' => $foreign->id, 'prompt' => 'Hijack', 'options' => ['a', 'b', 'c', 'd']]],
    ]));

    expect($foreign->refresh()->prompt)->not->toBe('Hijack')
        ->and($quiz->questions()->sole()->prompt)->toBe('Hijack');
});

// PRD §5: published quizzes are immutable, permanently.
it('never lets the creator edit a published or unpublished quiz', function (string $state) {
    $quiz = Quiz::factory()->{$state}()->create();
    $before = $quiz->questions()->pluck('prompt')->all();

    $this->actingAs($quiz->creator)->get("/studio/quizzes/{$quiz->id}/edit")->assertForbidden();
    $this->actingAs($quiz->creator)
        ->put("/studio/quizzes/{$quiz->id}", draftPayload(['title' => 'Changed']))
        ->assertForbidden();

    expect($quiz->refresh()->title)->not->toBe('Changed')
        ->and($quiz->questions()->pluck('prompt')->all())->toBe($before);
})->with(['published', 'unpublished']);

it('caps drafts at 15 questions when saving changes too', function () {
    $quiz = Quiz::factory()->withQuestions(3)->create();

    $this->actingAs($quiz->creator)->put("/studio/quizzes/{$quiz->id}", draftPayload(questions: 16))
        ->assertSessionHasErrors('questions');

    expect($quiz->questions()->count())->toBe(3);
});

it('rejects a payload that repeats a question id', function () {
    $quiz = Quiz::factory()->withQuestions(2)->create();
    $id = $quiz->questions->first()->id;

    $this->actingAs($quiz->creator)->put("/studio/quizzes/{$quiz->id}", draftPayload([
        'questions' => [
            ['id' => $id, 'prompt' => 'One', 'options' => ['a', 'b', 'c', 'd']],
            ['id' => $id, 'prompt' => 'Two', 'options' => ['a', 'b', 'c', 'd']],
        ],
    ]))->assertSessionHasErrors('questions.1.id');

    expect($quiz->questions()->count())->toBe(2);
});

// Defence in depth: the action itself refuses to change a non-draft (PRD §5).
it('refuses to save over a quiz that was published in the meantime', function () {
    $quiz = Quiz::factory()->withQuestions()->create();
    $stale = Quiz::query()->find($quiz->id); // loaded while still a draft
    app(PublishQuiz::class)->handle($quiz, true);

    expect(fn () => app(SaveDraft::class)
        ->handle($quiz->creator, draftPayload(['title' => 'Sneaky edit']), $stale))
        ->toThrow(LogicException::class);

    expect($quiz->refresh()->title)->not->toBe('Sneaky edit');
});
