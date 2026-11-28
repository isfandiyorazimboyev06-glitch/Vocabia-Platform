<?php

namespace App\Modules\Voting;

use App\Modules\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Voting module: Upvote toggle, own-quiz and unlisted rules, vote rate limit (PRD §9, Q7).
 */
final class VotingServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        // PRD §11 / Q11: votes per minute, per user (the route requires sign-in). Over
        // the limit, the message goes under the vote button like other refusals.
        RateLimiter::for('votes', fn (Request $request) => Limit::perMinute((int) config('voting.votes_per_minute'))
            ->by('user:'.$request->user()?->id)
            ->response(fn (Request $request, array $headers): RedirectResponse => back()
                ->withErrors(['vote' => 'Too many votes. Please wait a minute.'])
                ->withHeaders($headers)));
    }
}
