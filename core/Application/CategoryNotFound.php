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
    private function __construct(string $message, private readonly CategoryId $categoryId)
    {
        parent::__construct($message);
    }

    public static function withId(CategoryId $id): self
    {
        return new self(sprintf('There is no category with the id %s.', $id->toString()), $id);
    }

    /** The id that was not found, so an adapter can say which one without parsing the message. */
    public function categoryId(): CategoryId
    {
        return $this->categoryId;
    }
}
