<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Ports\BookRepository;

/** Finds one book by its id, so an adapter can show it without touching the repository. */
final class ShowBook
{
    public function __construct(private BookRepository $books) {}

    public function execute(BookId $id): Book
    {
        return $this->books->find($id) ?? throw BookNotFound::withId($id);
    }
}
