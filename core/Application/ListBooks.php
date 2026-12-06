<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Status;
use Bathys\Ports\BookRepository;

/**
 * A use case: list the shelf or the wishlist, optionally narrowed by a filter,
 * ordered by title with case ignored. Filtering and sorting live here, not in
 * the repository, so every storage gives the same answer. Books with equal
 * titles are ordered by id; a UUID v7 follows the time it was made, so
 * same-title books keep a stable order across page loads.
 */
final class ListBooks
{
    public function __construct(private BookRepository $books) {}

    /** @return list<Book> */
    public function execute(Status $status, ?BookFilter $filter = null): array
    {
        $found = array_values(array_filter(
            $this->books->all(),
            static fn (Book $book): bool => $book->status() === $status && ($filter === null || $filter->matches($book)),
        ));

        // strcmp, not <=>: <=> compares two numeric strings as numbers, so "9" would sort before "10".
        usort(
            $found,
            static fn (Book $a, Book $b): int => strcmp(mb_strtolower($a->title()->toString()), mb_strtolower($b->title()->toString()))
                ?: strcmp($a->id()->toString(), $b->id()->toString()),
        );

        return $found;
    }
}
