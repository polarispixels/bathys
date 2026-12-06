<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\InvalidValue;

/**
 * Thrown when a summary breaks a rule. Its own class, like InvalidTitle, so a
 * caller can tell a bad summary from a bad title.
 */
final class InvalidSummary extends InvalidValue
{
    public static function blank(): self
    {
        return new self('A summary cannot be blank.');
    }

    public static function tooLong(int $max): self
    {
        return new self("A summary cannot be longer than {$max} characters.");
    }

    public static function controlCharacters(): self
    {
        return new self('A summary cannot contain control characters other than line breaks.');
    }
}
