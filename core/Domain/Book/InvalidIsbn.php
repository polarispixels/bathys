<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\InvalidValue;

/**
 * Thrown when an ISBN breaks a rule. Its own class, so a caller can tell a bad
 * ISBN from a bad title.
 */
final class InvalidIsbn extends InvalidValue
{
    public static function notAnIsbn(string $given): self
    {
        return new self(self::quote($given).' is not a valid ISBN. An ISBN has 10 or 13 digits, and the last one is a check digit.');
    }
}
