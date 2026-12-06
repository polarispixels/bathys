<?php

declare(strict_types=1);

namespace Bathys\Domain\Category;

use Bathys\Domain\InvalidValue;

/**
 * Thrown when a category name breaks a rule. Its own class, so a caller can
 * tell a bad category name from a bad title.
 */
final class InvalidCategoryName extends InvalidValue
{
    public static function tooLong(int $max): self
    {
        return new self("A category name cannot be longer than {$max} characters.");
    }

    public static function blank(): self
    {
        return new self('A category name cannot be blank.');
    }
}
