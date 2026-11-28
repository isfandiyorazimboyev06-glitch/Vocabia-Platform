<?php

use App\Modules\Gameplay\Actions\StartRun;
use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Different players start the same strict quiz at the same instant, each still having an
 * overdue run on it (a closed tab). Closing those runs updates the quiz's counters
 * (Q3/Q4 + PRD §6 bookkeeping), so StartRun must lock the player's runs before the quiz
 * row; the other order makes PostgreSQL detect deadlocks between the starts. Checked with
 * PostgreSQL's own deadlock counter, since StartRun's retries would hide them otherwise.
 */
it('starts many players with overdue runs at once without deadlocks', function () {
    config(['cache.default' => 'database']); // the start lock is shared between processes
    $quiz = strictQuiz();
    $players = User::factory()->count(8)->create();

    // Each player left a strict run open five minutes ago: long past its deadline.
    Carbon::setTestNow(now()->subMinutes(5));
    $players->each(fn (User $player) => app(StartRun::class)->handle($quiz, $player, null));
    Carbon::setTestNow();

    $deadlocks = fn (): int => (int) DB::scalar('select deadlocks from pg_stat_database where datname = current_database()');
    DB::statement('select pg_stat_clear_snapshot()');
    $before = $deadlocks();

    DB::disconnect();
    $startAt = microtime(true) + 0.5;
    $pids = [];

    foreach ($players as $player) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            try {
                DB::reconnect();
                time_nanosleep(0, max(0, (int) (($startAt - microtime(true)) * 1e9)));
                app(StartRun::class)->handle($quiz, $player, null);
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
    // Statistics reach pg_stat_database shortly after the transactions end.
    usleep(1_200_000);
    DB::statement('select pg_stat_clear_snapshot()');

    $runs = QuizRun::query()->where('quiz_id', $quiz->id)->get();
    expect($runs->where('status', RunStatus::InProgress))->toHaveCount($players->count())
        ->and($runs->where('status', RunStatus::Failed)->where('failure_reason', FailureReason::Timeout))->toHaveCount($players->count())
        ->and($quiz->refresh()->runs_count)->toBe($players->count())
        ->and($deadlocks() - $before)->toBe(0);
})->group('pgsql');
