<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\InvalidValue;

/**
 * Thrown when inspectional notes break a rule. Its own class, like InvalidReadingNotes,
 * so a caller can tell bad inspectional notes from bad reading notes.
 */
final class InvalidInspectionalNotes extends InvalidValue
{
    public static function blank(): self
    {
        return new self('Inspectional notes cannot be blank.');
    }

    public static function tooLong(int $max): self
    {
        return new self("Inspectional notes cannot be longer than {$max} characters.");
    }

    public static function controlCharacters(): self
    {
        return new self('Inspectional notes cannot contain control characters other than line breaks and tabs.');
    }
}
