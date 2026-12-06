<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;

/**
 * What AddBook did. A repeat add of a wanted book moves the existing book to
 * the shelf instead of creating one; callers need to tell the two apart (an
 * HTTP adapter answers 200 for a move and 201 for a new book), so the result
 * says which happened rather than leaving them to guess from the book.
 */
final readonly class BookAdded
{
    private function __construct(
        private Book $book,
        private bool $movedFromWishlist,
    ) {}

    public static function created(Book $book): self
    {
        return new self($book, false);
    }

    public static function movedFromWishlist(Book $book): self
    {
        return new self($book, true);
    }

    public function book(): Book
    {
        return $this->book;
    }

    public function wasMovedFromWishlist(): bool
    {
        return $this->movedFromWishlist;
    }
}
