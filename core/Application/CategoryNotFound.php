<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Category\CategoryId;

/**
 * Raised when a use case is asked about a category that does not exist. Like
 * BookNotFound, it is its own class so an adapter can answer "not found"
 * without reading the message.
 */
final class CategoryNotFound extends \RuntimeException
{
    public static function withId(CategoryId $id): self
    {
        return new self(sprintf('There is no category with the id %s.', $id->toString()));
    }
}
