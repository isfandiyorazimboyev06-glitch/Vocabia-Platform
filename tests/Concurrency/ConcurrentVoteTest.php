<?php

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Voting\Actions\ToggleVote;
use App\Modules\Voting\Models\QuizVote;
use Illuminate\Support\Facades\DB;

/**
 * Q10 / PRD §9: upvotes_count changes in the same transaction as the vote row. Several
 * users vote on the same quiz at the same instant; the cached counter must equal the
 * number of vote rows (pgsql group, real row locks).
 */
it('keeps upvotes_count equal to the vote rows when many users vote at once', function () {
    $quiz = Quiz::factory()->published()->create();
    $voters = User::factory()->count(6)->create();

    DB::disconnect();
    $startAt = microtime(true) + 0.5;
    $pids = [];

    foreach ($voters as $voter) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            try {
                DB::reconnect();
                time_nanosleep(0, max(0, (int) (($startAt - microtime(true)) * 1e9)));
                app(ToggleVote::class)->handle($quiz, $voter);
            } catch (Throwable $e) {
                fwrite(STDERR, $e->getMessage().PHP_EOL);
            }
            posix_kill(getmypid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    DB::reconnect();

    expect(QuizVote::query()->where('quiz_id', $quiz->id)->count())->toBe(6)
        ->and($quiz->fresh()->upvotes_count)->toBe(6);
})->group('pgsql');

// A double click (or two tabs): the same user's toggles are serialised by the quiz row
// lock. Two toggles = vote then unvote; the counter must match the (zero) rows.
it('serialises one user’s simultaneous toggles', function () {
    $quiz = Quiz::factory()->published()->create();
    $voter = User::factory()->create();

    DB::disconnect();
    $startAt = microtime(true) + 0.5;
    $pids = [];

    foreach ([1, 2] as $ignored) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            try {
                DB::reconnect();
                time_nanosleep(0, max(0, (int) (($startAt - microtime(true)) * 1e9)));
                app(ToggleVote::class)->handle($quiz, $voter);
            } catch (Throwable $e) {
                fwrite(STDERR, $e->getMessage().PHP_EOL);
            }
            posix_kill(getmypid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    DB::reconnect();

    expect(QuizVote::query()->where('quiz_id', $quiz->id)->count())->toBe(0)
        ->and($quiz->fresh()->upvotes_count)->toBe(0);
})->group('pgsql');
