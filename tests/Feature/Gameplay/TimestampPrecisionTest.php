<?php

use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;

// PRD §6: strict timing is measured in milliseconds by the server, so current_issued_at
// must keep its milliseconds through a real PostgreSQL round trip (SQLite stores text).
it('keeps millisecond precision of run timestamps in PostgreSQL', function (string $at) {
    Carbon::setTestNow($at);
    $quiz = strictQuiz();
    $this->actingAs(User::factory()->create());

    $runId = $this->postJson("/q/{$quiz->ulid}/runs")->json('run');

    $stored = QuizRun::query()->find($runId)->current_issued_at;
    expect($stored->format('Y-m-d H:i:s.v'))->toBe(Carbon::parse($at)->format('Y-m-d H:i:s.v'));
})->with(['with ms' => '2026-12-01 10:00:00.123', 'trailing zero' => '2026-12-01 10:00:00.500', 'whole second' => '2026-12-01 10:00:00.000'])
    ->group('pgsql');
