<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;

/**
 * A port: an interface the core defines for something it needs from the
 * outside world, here a place to keep books. The core says what it needs and
 * never how it is done, so a database, or a plain array in a test, can stand
 * behind it without the core changing.
 */
interface BookRepository
{
    /** Stores the book. A book with an id already stored replaces that one. */
    public function save(Book $book): void;

    /** The book with this id, or null when there is none. */
    public function find(BookId $id): ?Book;

    /** Deletes the book. Removing an id that is not stored does nothing; the use case decides whether that is an error. */
    public function remove(BookId $id): void;

    /**
     * Every book, of both statuses. The order is not specified.
     *
     * @return list<Book>
     */
    public function all(): array;

    /**
     * Books whose status is on the shelf. The order is not specified.
     *
     * @return list<Book>
     */
    public function onShelf(): array;
}
