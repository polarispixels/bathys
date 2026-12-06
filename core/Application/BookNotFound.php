<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\BookId;

/**
 * Raised when a use case is asked about a book that is not in the catalog.
 * It is its own class so an adapter can turn it into a "not found" answer
 * without reading the message.
 */
final class BookNotFound extends \RuntimeException
{
    public static function withId(BookId $id): self
    {
        return new self(sprintf('There is no book with the id %s.', $id->toString()));
    }
}
