<?php

namespace App\Modules\Identity\Actions;

use Illuminate\Http\Request;

/**
 * The guest token of the current request (PRD §3, Q6), for other modules (e.g. Gameplay
 * run ownership). Null for signed-in users. It is set by Identity's EnsureGuestToken
 * middleware on every guest web request, including the very first visit.
 */
final class CurrentGuestToken
{
    /** Cookie name and request-attribute key. */
    public const KEY = 'guest_token';

    public function handle(Request $request): ?string
    {
        $token = $request->attributes->get(self::KEY);

        return is_string($token) ? $token : null;
    }
}
