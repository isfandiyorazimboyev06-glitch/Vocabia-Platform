<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\SignInWithGoogle;
use App\Modules\Identity\Exceptions\GoogleSignInFailed;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\ResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Google sign-in (PRD §3, §10): GET /auth/google/redirect and GET /auth/google/callback.
 */
final class GoogleAuthController
{
    public function redirect(Request $request): Response
    {
        $google = Socialite::driver('google')->redirect();

        // Reached from an Inertia visit (e.g. a members-only link while signed out):
        // an XHR can't follow a cross-origin redirect, so ask the client to navigate.
        if ($request->header('X-Inertia')) {
            return Inertia::location($google->getTargetUrl());
        }

        return $google;
    }

    public function callback(Request $request, SignInWithGoogle $signIn): RedirectResponse
    {
        // The user cancelled on Google's consent screen (or Google reported an error).
        if ($request->filled('error')) {
            return $this->failed('google_error', ['error' => Str::limit($request->string('error')->toString(), 64)]);
        }

        try {
            $user = $signIn->handle(Socialite::driver('google')->user());
        } catch (InvalidStateException|GoogleSignInFailed $e) {
            return $this->failed($e::class, ['message' => $e->getMessage()]);
        } catch (GuzzleException $e) {
            // Log only the type and HTTP status, never Google's response body.
            return $this->failed($e::class, [
                'status' => $e instanceof ResponseException ? $e->getResponse()->getStatusCode() : null,
            ]);
        }

        // Stay signed in across browser restarts (approved in M1).
        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function failed(string $reason, array $context = []): RedirectResponse
    {
        Log::warning('Google sign-in failed', ['reason' => $reason, ...$context]);

        Inertia::flash('toast', [
            'type' => 'error',
            'message' => 'Google sign-in didn’t complete. Please try again.',
        ]);

        return redirect('/');
    }
}
