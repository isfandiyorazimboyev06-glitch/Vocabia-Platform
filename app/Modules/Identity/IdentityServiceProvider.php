<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Http\Middleware\EnsureGuestToken;
use App\Modules\ModuleServiceProvider;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel;

/**
 * Identity module: Google sign-in, guest token cookie, logout (PRD §3, Q6).
 */
final class IdentityServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        // Registered here rather than in bootstrap/app.php, so the middleware stays
        // private to the module. Runs on every web request, after the session has
        // started.
        // - Through the HTTP kernel: it re-syncs the router's groups per request, so a
        //   router-only push would be lost.
        // - By the contract: that is the app's kernel singleton; the concrete class name
        //   would build a second, unused kernel.
        $kernel = $this->app->make(Kernel::class);
        $kernel->appendMiddlewareToGroup('web', EnsureGuestToken::class);

        // Order matters: after authentication (it needs to know whether the visitor is
        // signed in) and BEFORE throttling, so per-guest rate limits (Q11) see the token.
        // Without this, route middleware like `throttle` ran first and guests on one IP
        // shared a limit.
        $kernel->addToMiddlewarePriorityAfter(AuthenticatesRequests::class, EnsureGuestToken::class);
    }
}
