<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Actions\CurrentGuestToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifies guests by a random `guest_token` in a long-lived cookie (PRD §3).
 *
 * - Issued on a guest's first visit; refreshed on every visit, max lifetime 400 days (Q6).
 * - Signed-in users are left alone; guest history is not carried over at signup (§3).
 * - The cookie is encrypted by Laravel, HttpOnly and Secure.
 *
 * Other modules read the current token with the CurrentGuestToken Action (set even on
 * the very first visit, before the browser has stored the cookie).
 */
final class EnsureGuestToken
{
    private const COOKIE = CurrentGuestToken::KEY;

    /** 400 days, in minutes (Q6). */
    private const LIFETIME_MINUTES = 400 * 24 * 60;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            return $next($request);
        }

        $token = $request->cookie(self::COOKIE);

        if (! is_string($token) || ! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            $token = Str::random(40);
        }

        $request->attributes->set(self::COOKIE, $token);

        Cookie::queue(Cookie::make(
            self::COOKIE,
            $token,
            self::LIFETIME_MINUTES,
            path: '/',
            secure: true,
            httpOnly: true,
            sameSite: 'lax',
        ));

        return $next($request);
    }
}
