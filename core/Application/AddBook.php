<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Ports\BookRepository;
use Bathys\Ports\Clock;
use Bathys\Ports\IdGenerator;

/**
 * A use case: one thing a person can do with the app, written as a small class
 * with one method. It builds domain objects and talks to the outside only
 * through ports, so controllers and tests call it the same way.
 *
 * Adding a book the catalog already holds (same ISBN) is not an error in one
 * case: a wanted book that is now being added for the shelf has simply been
 * bought, so it moves to the shelf, and the result says so. Every other repeat is refused.
 */
final class AddBook
{
    public function __construct(
        private BookRepository $books,
        private IdGenerator $ids,
        private Clock $clock,
    ) {}

    /**
     * @param  list<Author>  $authors
     */
    public function execute(
        Title $title,
        array $authors = [],
        Status $status = Status::OnShelf,
        ?Isbn $isbn = null,
        ?CoverUrl $coverUrl = null,
    ): BookAdded {
        if ($isbn !== null) {
            $existing = $this->bookHolding($isbn);

            if ($existing !== null) {
                if ($existing->isWanted() && $status === Status::OnShelf) {
                    $existing->moveToShelf();
                    $this->books->save($existing);

                    return BookAdded::movedFromWishlist($existing);
                }

                throw BookAlreadyInCatalog::holding($isbn, $existing);
            }
        }

        $book = Book::add($this->ids->nextBookId(), $title, $this->clock->now(), $status);
        $book->creditAuthors(...$authors);
        $book->assignIsbn($isbn);
        $book->changeCover($coverUrl);

        $this->books->save($book);

        return BookAdded::created($book);
    }

    private function bookHolding(Isbn $isbn): ?Book
    {
        foreach ($this->books->all() as $book) {
            if ($book->isbn()?->equals($isbn) === true) {
                return $book;
            }
        }

        return null;
    }
}
