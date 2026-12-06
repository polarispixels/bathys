<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Status;
use Bathys\Ports\BookRepository;

/** Moves a book between the shelf and the wishlist. Moving it where it already is changes nothing. */
final class MoveBook
{
    public function __construct(private BookRepository $books) {}

    public function execute(BookId $id, Status $to): Book
    {
        $book = $this->books->find($id) ?? throw BookNotFound::withId($id);

        match ($to) {
            Status::OnShelf => $book->moveToShelf(),
            Status::Wanted => $book->moveToWishlist(),
        };

        $this->books->save($book);

        return $book;
    }
}
