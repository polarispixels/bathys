<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\InvalidValue;

/**
 * Thrown when reading notes break a rule. Its own class, like InvalidSummary,
 * so a caller can tell bad notes from a bad summary.
 */
final class InvalidReadingNotes extends InvalidValue
{
    public static function blank(): self
    {
        return new self('Reading notes cannot be blank.');
    }

    public static function tooLong(int $max): self
    {
        return new self("Reading notes cannot be longer than {$max} characters.");
    }

    public static function controlCharacters(): self
    {
        return new self('Reading notes cannot contain control characters other than line breaks and tabs.');
    }
}
