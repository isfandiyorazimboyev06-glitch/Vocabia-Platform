<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\GoogleSignInFailed;
use App\Modules\Identity\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as GoogleUser;

/**
 * Finds or creates the account for a Google sign-in (PRD §3):
 *  - first sign-in: the account is created from Google's id, display name, email and avatar
 *  - every later sign-in: name and avatar refresh; the email is kept as first stored
 */
final class SignInWithGoogle
{
    /** Column length of name / avatar_url (varchar 255). SQLite wouldn't enforce it. */
    private const MAX_LENGTH = 255;

    public function handle(GoogleUser $google): User
    {
        $googleId = (string) $google->getId();
        $name = mb_substr(trim((string) $google->getName()), 0, self::MAX_LENGTH);
        $email = trim((string) $google->getEmail());
        $avatar = (string) $google->getAvatar();
        // An over-long avatar URL can't be stored intact; show initials instead.
        $avatar = ($avatar === '' || strlen($avatar) > self::MAX_LENGTH) ? null : $avatar;

        if ($googleId === '' || $name === '' || $email === '' || strlen($email) > self::MAX_LENGTH) {
            throw GoogleSignInFailed::incompleteProfile();
        }

        $user = User::query()->where('google_id', $googleId)->first();

        if ($user !== null) {
            $user->update(['name' => $name, 'avatar_url' => $avatar]);

            return $user;
        }

        // A different Google account already owns this email (the column is unique, §4).
        if (User::query()->where('email', $email)->exists()) {
            throw GoogleSignInFailed::emailInUse();
        }

        $user = new User(['name' => $name, 'email' => $email, 'avatar_url' => $avatar]);

        try {
            // Its own (nested = savepoint) transaction: on PostgreSQL a failed INSERT
            // would otherwise abort a surrounding transaction and the lookup below.
            DB::transaction(fn () => $user->forceFill(['google_id' => $googleId])->save());
        } catch (UniqueConstraintViolationException) {
            // Two first sign-ins raced. If the other one created this Google account,
            // use it; otherwise the email belongs to a different Google account.
            $existing = User::query()->where('google_id', $googleId)->first()
                ?? throw GoogleSignInFailed::emailInUse();
            $existing->update(['name' => $name, 'avatar_url' => $avatar]);

            return $existing;
        }

        return $user;
    }
}
