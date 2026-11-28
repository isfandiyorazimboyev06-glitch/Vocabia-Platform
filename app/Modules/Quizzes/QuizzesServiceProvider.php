<?php

namespace App\Modules\Quizzes;

use App\Modules\ModuleServiceProvider;
use App\Modules\Quizzes\Models\Quiz;
use App\Modules\Quizzes\Policies\QuizPolicy;
use Illuminate\Support\Facades\Gate;

/**
 * Quizzes module: authoring, lifecycle, publish validation, Creator Studio
 * (PRD §4, §5, §7).
 *
 * The policy is registered here (it lives in the module, not app/Policies). Other
 * modules check abilities by name through the Gate instead of importing the policy:
 * `manage` = the creator, any status (e.g. Analytics stats: `->can('manage', 'quiz')`);
 * `update` = the creator, draft only.
 */
final class QuizzesServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Gate::policy(Quiz::class, QuizPolicy::class);
    }
}
