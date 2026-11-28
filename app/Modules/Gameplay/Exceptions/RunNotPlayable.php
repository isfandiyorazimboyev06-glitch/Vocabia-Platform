<?php

namespace App\Modules\Gameplay\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The run can't take this request: it's already finished, it's the other mode's
 * endpoint, or the answer is for a question other than the current one. Rendered as
 * HTTP 409.
 */
final class RunNotPlayable extends ConflictHttpException
{
    public static function finished(): self
    {
        return new self('This run has already ended.');
    }

    public static function staleQuestion(): self
    {
        return new self('This answer is for a question other than the current one.');
    }

    public static function busy(): self
    {
        return new self('Another start of this quiz is still in progress. Try again.');
    }

    public static function wrongMode(): self
    {
        return new self('This endpoint is for the other game mode.');
    }
}
