<?php

namespace App\Modules\Progress;

use App\Modules\ModuleServiceProvider;
use App\Modules\Progress\Support\PlayHistory;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Progress module: Player history: My plays, sidebar recent plays, "Your stats" (PRD §7, Q2).
 */
final class ProgressServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        // PRD §7 layout: the sidebar's 5 most recently attempted quizzes, on every page
        // for signed-in users (guests see the sign-in card). Lazy: only evaluated when an
        // Inertia page is rendered.
        Inertia::share('recent_plays', function (Request $request) {
            $user = $request->user();

            return $user === null ? null : PlayHistory::recent($user);
        });
    }
}
