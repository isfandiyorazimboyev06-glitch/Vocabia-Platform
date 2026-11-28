<?php

namespace App\Modules\Gameplay\Enums;

/**
 * PRD §4 quiz_runs.status. Passed and failed runs are finished (counted); abandoned runs
 * are not (PRD §4 "runs_count: finished runs").
 */
enum RunStatus: string
{
    case InProgress = 'in_progress';
    case Passed = 'passed';
    case Failed = 'failed';
    case Abandoned = 'abandoned';
}
