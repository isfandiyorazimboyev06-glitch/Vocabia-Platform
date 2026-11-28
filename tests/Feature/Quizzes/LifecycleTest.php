<?php

use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\Schema;

// PRD §4 schema.
it('matches the PRD quizzes and questions schema', function () {
    expect(Schema::getColumnListing('quizzes'))->toEqualCanonicalizing([
        'id', 'ulid', 'user_id', 'title', 'description', 'mode', 'seconds_per_question', 'status',
        'is_listed', 'published_at', 'upvotes_count', 'runs_count', 'passes_count', 'reached_sum',
        'created_at', 'updated_at',
    ])->and(Schema::getColumnListing('questions'))->toEqualCanonicalizing([
        'id', 'quiz_id', 'position', 'prompt', 'options', 'correct_option_index', 'created_at', 'updated_at',
    ]);
});

// PRD §5: unpublish.
it('unpublishes a published quiz', function () {
    $quiz = Quiz::factory()->published()->create();

    $this->actingAs($quiz->creator)->post("/studio/quizzes/{$quiz->id}/unpublish")->assertRedirect('/studio');

    expect($quiz->refresh()->status)->toBe(QuizStatus::Unpublished);
});

it('only unpublishes published quizzes', function (string $state) {
    $quiz = $state === 'draft' ? Quiz::factory()->create() : Quiz::factory()->unpublished()->create();

    $this->actingAs($quiz->creator)->post("/studio/quizzes/{$quiz->id}/unpublish")->assertForbidden();
})->with(['draft', 'unpublished']);

// PRD §5: only drafts can be deleted (hard delete, cascading).
it('hard-deletes a draft and its questions', function () {
    $quiz = Quiz::factory()->withQuestions(3)->create();

    $this->actingAs($quiz->creator)->delete("/studio/quizzes/{$quiz->id}")->assertRedirect('/studio');

    expect(Quiz::query()->find($quiz->id))->toBeNull()
        ->and(Question::query()->where('quiz_id', $quiz->id)->count())->toBe(0);
});

it('never deletes published or unpublished quizzes', function (string $state) {
    $quiz = Quiz::factory()->{$state}()->create();

    $this->actingAs($quiz->creator)->delete("/studio/quizzes/{$quiz->id}")->assertForbidden();

    expect(Quiz::query()->find($quiz->id))->not->toBeNull();
})->with(['published', 'unpublished']);

// PRD §5: "Duplicate as draft". The copy starts with no runs, analytics or votes.
it('duplicates a published or unpublished quiz as a new draft', function (string $state) {
    $original = Quiz::factory()->{$state}()->create([
        'upvotes_count' => 7, 'runs_count' => 20, 'passes_count' => 4, 'reached_sum' => 60,
    ]);

    $this->actingAs($original->creator)->post("/studio/quizzes/{$original->id}/duplicate");

    $copy = Quiz::query()->whereKeyNot($original->id)->sole();
    expect($copy->status)->toBe(QuizStatus::Draft)
        ->and($copy->title)->toBe($original->title)
        ->and($copy->description)->toBe($original->description)
        ->and($copy->mode)->toBe($original->mode)
        ->and($copy->seconds_per_question)->toBe($original->seconds_per_question)
        ->and($copy->user_id)->toBe($original->user_id)
        ->and($copy->ulid)->not->toBe($original->ulid)
        ->and($copy->published_at)->toBeNull()
        ->and([$copy->upvotes_count, $copy->runs_count, $copy->passes_count, $copy->reached_sum])->toBe([0, 0, 0, 0])
        ->and($copy->questions->map->only(['position', 'prompt', 'options', 'correct_option_index'])->all())
        ->toBe($original->questions->map->only(['position', 'prompt', 'options', 'correct_option_index'])->all())
        ->and($copy->questions->pluck('id')->intersect($original->questions->pluck('id')))->toBeEmpty();

    expect($original->refresh()->status)->toBe(QuizStatus::from($state === 'published' ? 'published' : 'unpublished'));
})->with(['published', 'unpublished']);

it('opens the copy in the editor', function () {
    $original = Quiz::factory()->published()->create();

    $response = $this->actingAs($original->creator)->post("/studio/quizzes/{$original->id}/duplicate");

    $copy = Quiz::query()->whereKeyNot($original->id)->sole();
    $response->assertRedirect("/studio/quizzes/{$copy->id}/edit");
});

it('does not duplicate drafts (they are edited directly)', function () {
    $quiz = Quiz::factory()->create();

    $this->actingAs($quiz->creator)->post("/studio/quizzes/{$quiz->id}/duplicate")->assertForbidden();
});
