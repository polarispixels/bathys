<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Category\CategoryId;
use Bathys\Ports\BookRepository;
use Bathys\Ports\CategoryRepository;

/**
 * Removes a category and takes it off every book that was in it. No book is
 * removed, even one whose only category this was. The steps are not one
 * transaction: a failure part way leaves some books changed and the category
 * still there. Running it again finishes a half-done removal, because books
 * are changed first and the category is deleted last. In the database the
 * link table cascades, so a deleted category can never stay attached to a book.
 */
final class RemoveCategory
{
    public function __construct(
        private CategoryRepository $categories,
        private BookRepository $books,
    ) {}

    public function execute(CategoryId $id): void
    {
        $this->categories->find($id) ?? throw CategoryNotFound::withId($id);

        foreach ($this->books->all() as $book) {
            if ($book->isIn($id)) {
                $book->uncategorize($id);
                $this->books->save($book);
            }
        }

        $this->categories->remove($id);
    }
}
