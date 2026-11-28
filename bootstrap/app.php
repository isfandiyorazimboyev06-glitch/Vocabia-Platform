<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // No trusted proxies, on purpose: Caddy talks to PHP over FastCGI (dev and
        // production), so PHP already gets the visitor's address as REMOTE_ADDR and
        // HTTPS=on for https requests. X-Forwarded-* headers are ignored, so nobody can
        // fake their address to get around the per-IP limits (PRD §11). If a proxy or CDN
        // is ever put in front of Caddy, trust exactly its addresses here.

        // Sign-in is Google only (PRD §3): signed-out visitors on a members-only page go
        // straight to Google and come back afterwards (`intended`). Signed-in users who
        // open the sign-in URL go home.
        $middleware->redirectGuestsTo(fn () => route('auth.google.redirect'));
        $middleware->redirectUsersTo('/');

        $middleware->encryptCookies(except: ['appearance']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Friendly error pages inside the site layout (docs/features/ux-improvements.md
        // #1). JSON endpoints (the play screen's runs) keep their JSON errors; in debug
        // mode 500s keep Laravel's error page for developers.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if ($request->expectsJson()) {
                return $response;
            }

            if ($status === 419) {
                Inertia::flash('toast', ['type' => 'error', 'message' => 'This page expired. Please try again.']);

                // 303: browsers follow it with GET (a 302 would resend PUT / DELETE).
                return back(303);
            }

            // Page loads only: a failed form submit keeps Inertia's error dialog over
            // the page, so unsaved edits (e.g. in the quiz editor) aren't lost.
            $friendly = $request->isMethod('GET') && (
                in_array($status, [403, 404, 429], true)
                || (in_array($status, [500, 503], true) && ! config('app.debug'))
            );

            if (! $friendly) {
                return $response;
            }

            try {
                // The error may come before HandleInertiaRequests ran (e.g. a missing
                // quiz in route model binding): give the layout its shared props anyway.
                $inertia = app(HandleInertiaRequests::class);
                Inertia::version(fn () => $inertia->version($request));
                Inertia::share($inertia->share($request));

                return Inertia::render('ErrorPage', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            } catch (Throwable) {
                // E.g. the database is down: the layout's shared props need it. Never
                // fail while handling a failure; fall back to Laravel's plain page.
                return $response;
            }
        });
    })->create();
