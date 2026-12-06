<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Depth;
use Bathys\Ports\BookRepository;

/** Sets how deeply a book has been read: any level, at any time, on the shelf or the wishlist. */
final class SetDepth
{
    public function __construct(private BookRepository $books) {}

    public function execute(BookId $id, Depth $depth): Book
    {
        $book = $this->books->find($id) ?? throw BookNotFound::withId($id);

        $book->setDepth($depth);

        $this->books->save($book);

        return $book;
    }
}
