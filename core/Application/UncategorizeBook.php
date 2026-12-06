<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Category\CategoryId;
use Bathys\Ports\BookRepository;

/** Takes a book out of a category. It does not check the category exists: letting go of a missing one is harmless. */
final class UncategorizeBook
{
    public function __construct(private BookRepository $books) {}

    public function execute(BookId $bookId, CategoryId $categoryId): Book
    {
        $book = $this->books->find($bookId) ?? throw BookNotFound::withId($bookId);

        $book->uncategorize($categoryId);
        $this->books->save($book);

        return $book;
    }
}
