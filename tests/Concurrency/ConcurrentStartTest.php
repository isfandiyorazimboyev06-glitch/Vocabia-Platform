<?php

use App\Modules\Gameplay\Actions\StartRun;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Support\Facades\DB;

/**
 * Q10: real concurrency needs real PostgreSQL row locks, so this runs only in the pgsql
 * group (make test-pgsql). Several processes start a run for the same player at the same
 * instant; PRD §6 start step 2 means exactly one run may remain in progress.
 */
it('leaves exactly one run in progress when a player starts several at once', function () {
    // The per-player start lock must be shared between processes, as in dev and
    // production (database cache store, Q11), not the tests' in-memory store.
    config(['cache.default' => 'database']);
    $quiz = Quiz::factory()->published()->create(['seconds_per_question' => 10]);
    $player = User::factory()->create();
    $processes = 5;

    // Children must not share the parent's database socket.
    DB::disconnect();
    $startAt = microtime(true) + 0.5; // a common start instant, to make the starts overlap
    $pids = [];

    for ($i = 0; $i < $processes; $i++) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            try {
                DB::reconnect();
                time_nanosleep(0, max(0, (int) (($startAt - microtime(true)) * 1e9)));
                app(StartRun::class)->handle($quiz, $player, null);
            } catch (Throwable $e) {
                fwrite(STDERR, $e->getMessage().PHP_EOL);
            }
            // End the child immediately, skipping PHPUnit's shutdown handlers. Success is
            // checked by the parent: every child must have created its run.
            posix_kill(getmypid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
    }

    DB::reconnect();

    $runs = QuizRun::query()->where('quiz_id', $quiz->id)->get();
    expect($runs)->toHaveCount($processes)
        ->and($runs->where('status', RunStatus::InProgress))->toHaveCount(1)
        ->and($runs->where('status', RunStatus::Abandoned))->toHaveCount($processes - 1);
})->group('pgsql');
