<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Category\CategoryId;
use Bathys\Ports\BookRepository;
use Bathys\Ports\CategoryRepository;

/** Puts a book in a category. The category must exist, so a book never points at nothing. */
final class CategorizeBook
{
    public function __construct(
        private BookRepository $books,
        private CategoryRepository $categories,
    ) {}

    public function execute(BookId $bookId, CategoryId $categoryId): Book
    {
        $book = $this->books->find($bookId) ?? throw BookNotFound::withId($bookId);
        $this->categories->find($categoryId) ?? throw CategoryNotFound::withId($categoryId);

        $book->categorize($categoryId);
        $this->books->save($book);

        return $book;
    }
}
