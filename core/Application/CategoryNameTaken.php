<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Category\CategoryName;

/** Raised when a category would take a name another category already has, ignoring case. */
final class CategoryNameTaken extends \RuntimeException
{
    public static function named(CategoryName $name): self
    {
        return new self(sprintf('There is already a category named "%s".', $name->toString()));
    }
}
