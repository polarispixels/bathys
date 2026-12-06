<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\InvalidValue;

/**
 * Thrown when a cover address breaks a rule. Its own class, so a caller can
 * tell a bad cover from a bad ISBN.
 */
final class InvalidCoverUrl extends InvalidValue
{
    public static function notAnHttpsUrl(string $given): self
    {
        return new self(self::quote($given).' is not a usable cover address. A cover must be an https web address.');
    }
}
