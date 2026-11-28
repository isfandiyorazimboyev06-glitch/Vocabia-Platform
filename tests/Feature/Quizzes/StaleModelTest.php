<?php

use App\Modules\Quizzes\Actions\AdjustUpvotes;
use App\Modules\Quizzes\Actions\DeleteDraft;
use App\Modules\Quizzes\Actions\PublishQuiz;
use App\Modules\Quizzes\Actions\RecordCountedRun;
use App\Modules\Quizzes\Actions\UnpublishQuiz;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Exceptions\QuizChanged;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\Route;

// Actions must decide on the row as it is now, not on a model loaded earlier (e.g. a
// second browser tab).

// PRD §5: published quizzes can never be deleted, even if the delete request loaded the
// quiz while it was still a draft.
it('refuses to delete a draft that was published in the meantime', function () {
    $stale = Quiz::factory()->withQuestions()->create();
    Quiz::query()->whereKey($stale->id)->update(['status' => QuizStatus::Published, 'published_at' => now()]);

    expect(fn () => app(DeleteDraft::class)->handle($stale))->toThrow(LogicException::class)
        ->and(Quiz::query()->whereKey($stale->id)->exists())->toBeTrue();
});

it('keeps the row’s updated_at when counters change, whatever the model holds', function (Closure $count) {
    $stale = Quiz::factory()->published()->create(['updated_at' => '2026-01-01 00:00:00']);
    Quiz::query()->whereKey($stale->id)->update(['updated_at' => '2026-06-01 00:00:00']);

    $count($stale);

    expect($stale->fresh()->updated_at->toDateTimeString())->toBe('2026-06-01 00:00:00');
})->with([
    'counted run' => [fn (Quiz $quiz) => app(RecordCountedRun::class)->handle($quiz, 3, false)],
    'upvote' => [fn (Quiz $quiz) => app(AdjustUpvotes::class)->handle($quiz, 1)],
]);

// Two tabs: the second action finds the quiz changed and is refused with QuizChanged
// (a message, not a 500).
it('refuses publish or unpublish when another tab already did it', function () {
    $published = Quiz::factory()->published()->create();
    expect(fn () => app(PublishQuiz::class)->handle($published, true))->toThrow(QuizChanged::class);

    $stale = Quiz::factory()->published()->create(); // the tab still thinks it's published
    Quiz::query()->whereKey($stale->id)->update(['status' => QuizStatus::Unpublished]);
    expect(fn () => app(UnpublishQuiz::class)->handle($stale))->toThrow(QuizChanged::class);
});

it('renders a stale-tab refusal as a message in Creator Studio, even from the editor', function () {
    $draft = Quiz::factory()->withQuestions()->create();
    $this->actingAs($draft->creator);
    Quiz::query()->whereKey($draft->id)->update(['status' => QuizStatus::Published, 'published_at' => now()]);

    // Simulate the stale delete reaching the Action (the policy would refuse first today).
    Route::middleware('web')->delete('/_test/stale/{id}', fn (int $id) => app(DeleteDraft::class)->handle(Quiz::query()->findOrFail($id)->forceFill(['status' => QuizStatus::Draft])));

    // Coming from the editor: going "back" there would hit the 403 page (no longer a draft).
    $this->from("/studio/quizzes/{$draft->id}/edit")->delete("/_test/stale/{$draft->id}")
        ->assertStatus(303)
        ->assertRedirect('/studio')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'This quiz was published in another tab, so it can no longer be deleted.']);
    expect(Quiz::query()->whereKey($draft->id)->exists())->toBeTrue();
});
