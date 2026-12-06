<?php

declare(strict_types=1);

namespace Bathys\Domain;

/**
 * Thrown when typed text is not fit to be a name: it is not valid UTF-8, or it
 * holds a control character, or one of the bidirectional controls that can make
 * text display in a different order than it is stored.
 */
final class InvalidText extends InvalidValue
{
    public static function notUtf8(): self
    {
        return new self('Text must be valid UTF-8.');
    }

    public static function controlCharacters(): self
    {
        return new self('Text cannot contain control characters.');
    }
}
