<?php

namespace App\Modules\Identity\Exceptions;

use RuntimeException;

/**
 * Google sign-in could not complete. The callback turns it into a sign-in error message;
 * the reason is for logs only and is never shown to the user.
 */
final class GoogleSignInFailed extends RuntimeException
{
    public static function incompleteProfile(): self
    {
        return new self('Google did not return an id, name and email.');
    }

    public static function emailInUse(): self
    {
        return new self('The email already belongs to an account with a different Google id.');
    }
}
