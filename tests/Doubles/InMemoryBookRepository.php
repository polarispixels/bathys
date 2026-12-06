<?php

declare(strict_types=1);

namespace Tests\Doubles;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Ports\BookRepository;

/**
 * A fake (one kind of test double): a small working stand-in for a port, here
 * keeping books in an array. Unlike a mock, it does not check which calls
 * happened. It really stores and returns books, and the shared repository
 * suite proves it behaves like the real database repository.
 *
 * It stores a copy on save and hands back copies on read. A real database
 * returns a fresh object every time, so a use case that changes a loaded book
 * and forgets to save must lose the change here too, and fail its test.
 */
final class InMemoryBookRepository implements BookRepository
{
    /** @var array<string, Book> */
    private array $books = [];

    public function save(Book $book): void
    {
        $this->books[$book->id()->toString()] = clone $book;
    }

    public function find(BookId $id): ?Book
    {
        $book = $this->books[$id->toString()] ?? null;

        return $book === null ? null : clone $book;
    }

    public function remove(BookId $id): void
    {
        unset($this->books[$id->toString()]);
    }

    public function all(): array
    {
        return array_values(array_map(static fn (Book $book): Book => clone $book, $this->books));
    }

    public function onShelf(): array
    {
        return array_values(array_map(
            static fn (Book $book): Book => clone $book,
            array_filter($this->books, static fn (Book $book): bool => $book->isOnShelf()),
        ));
    }
}
