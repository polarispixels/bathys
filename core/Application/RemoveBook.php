<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\BookId;
use Bathys\Ports\BookRepository;

/**
 * Deletes a book. A book that is already gone is an error, not a quiet
 * success, so a stale screen hears that its view was out of date.
 */
final class RemoveBook
{
    public function __construct(private BookRepository $books) {}

    public function execute(BookId $id): void
    {
        if ($this->books->find($id) === null) {
            throw BookNotFound::withId($id);
        }

        $this->books->remove($id);
    }
}
