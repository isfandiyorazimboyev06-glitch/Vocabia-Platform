<?php

namespace App\Modules\Gameplay\Actions;

use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Gameplay\Support\PlayAccess;
use App\Modules\Gameplay\Support\RunPresenter;
use App\Modules\Quizzes\Enums\QuizStatus;
use Carbon\CarbonInterface;

/**
 * PRD §5 unpublishing effects: other players' runs still in progress are closed on
 * their next request, using the RunAbandoner rules (Q3). The creator's own runs and
 * draft test runs are unaffected.
 *
 * Returns the closed-run response, or null when the run may continue.
 */
final class CloseUnavailableRun
{
    public function __construct(private readonly RunAbandoner $abandoner) {}

    /**
     * @return array<string, mixed>|null
     */
    public function handle(QuizRun $run, CarbonInterface $now): ?array
    {
        $quiz = $run->quiz;

        if ($run->is_test_run
            || $quiz->status === QuizStatus::Published
            || PlayAccess::isCreator($quiz, $run->user)) {
            return null;
        }

        $this->abandoner->handle($run, $now);

        return ['verdict' => 'unavailable', 'result' => RunPresenter::result($run, null)];
    }
}
