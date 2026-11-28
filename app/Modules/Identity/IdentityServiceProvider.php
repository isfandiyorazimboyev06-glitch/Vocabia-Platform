<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Http\Middleware\EnsureGuestToken;
use App\Modules\ModuleServiceProvider;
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
        $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', EnsureGuestToken::class);
    }
}
