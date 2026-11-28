<?php

use App\Modules\Quizzes\Actions\AdjustUpvotes;
use App\Modules\Quizzes\Actions\DeleteDraft;
use App\Modules\Quizzes\Actions\RecordCountedRun;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;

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
