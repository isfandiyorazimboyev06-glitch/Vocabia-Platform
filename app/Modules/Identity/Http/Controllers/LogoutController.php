<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\CurrentGuestToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;

/**
 * POST /logout (PRD §10). Safe to call when already signed out.
 */
final class LogoutController
{
    public function __invoke(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Owner decision (M1): after logout the browser starts as a fresh guest, so the
        // next person on a shared device doesn't inherit the earlier guest history.
        Cookie::queue(Cookie::forget(CurrentGuestToken::KEY));
        // Shared devices: Back mustn't show the signed-in pages from history.
        Inertia::clearHistory();

        return redirect('/');
    }
}
