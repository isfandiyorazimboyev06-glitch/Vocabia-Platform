<?php

namespace App\Modules\Gameplay;

use App\Modules\Gameplay\Actions\DeleteTestRuns;
use App\Modules\Identity\Actions\CurrentGuestToken;
use App\Modules\ModuleServiceProvider;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Gameplay module: strict and casual runs, timing, sudden death, end-of-run
 * bookkeeping, run rate limit (PRD §6, §11, Q1–Q6, Q11).
 */
final class GameplayServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        $this->registerRateLimiter();
        $this->deleteTestRunsOnGameplayChanges();
    }

    /**
     * PRD §11 / Q11: run starts per minute, per user or per guest token + IP. Guests also
     * get a per-IP backstop (owner decision M3a #3), because dropping the cookie yields a
     * fresh token and so a fresh per-token bucket.
     */
    private function registerRateLimiter(): void
    {
        RateLimiter::for('run-starts', function (Request $request) {
            $perMinute = (int) config('gameplay.run_starts_per_minute');

            if ($request->user() !== null) {
                return Limit::perMinute($perMinute)->by('user:'.$request->user()->id);
            }

            return [
                Limit::perMinute($perMinute)
                    ->by('guest:'.app(CurrentGuestToken::class)->handle($request).'|'.$request->ip()),
                Limit::perMinute((int) config('gameplay.guest_run_starts_per_minute_per_ip'))
                    ->by('guest-ip:'.$request->ip()),
            ];
        });
    }

    /**
     * Q5: only gameplay-affecting draft changes delete test runs (questions, options,
     * correct answers, timer, mode). Title, description and authoring order don't.
     * Gameplay listens to the Quizzes models' events (Models are public; see
     * app/Modules/README.md), so Quizzes needn't know about runs.
     */
    private function deleteTestRunsOnGameplayChanges(): void
    {
        $delete = fn (int $quizId) => app(DeleteTestRuns::class)->handle($quizId);
        $isDraft = fn (int $quizId) => Quiz::query()->whereKey($quizId)->where('status', 'draft')->exists();

        Quiz::updated(function (Quiz $quiz) use ($delete) {
            if ($quiz->isDraft() && $quiz->wasChanged(['mode', 'seconds_per_question'])) {
                $delete($quiz->id);
            }
        });

        // Listeners must not return a value: `false` from a `deleting` listener would
        // cancel the delete.
        Question::created(function (Question $q) use ($delete, $isDraft): void {
            if ($isDraft($q->quiz_id)) {
                $delete($q->quiz_id);
            }
        });
        // `deleting` (before the row goes): run_answers.question_id is a plain foreign
        // key, so the draft's test runs must be gone before its question is.
        Question::deleting(function (Question $q) use ($delete, $isDraft): void {
            if ($isDraft($q->quiz_id)) {
                $delete($q->quiz_id);
            }
        });
        Question::updated(function (Question $q) use ($delete, $isDraft) {
            if ($q->wasChanged(['prompt', 'options', 'correct_option_index']) && $isDraft($q->quiz_id)) {
                $delete($q->quiz_id);
            }
        });
    }
}
