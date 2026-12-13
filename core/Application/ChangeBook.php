<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Status;
use Bathys\Ports\BookRepository;
use Bathys\Ports\CategoryRepository;

/**
 * Applies a partial change to one book as a single step. Every check runs
 * before any change is made and the book is saved once, so a change that
 * names a good title and a missing category leaves the title as it was.
 */
final class ChangeBook
{
    public function __construct(
        private BookRepository $books,
        private CategoryRepository $categories,
    ) {}

    public function execute(BookId $id, BookChanges $changes): Book
    {
        $book = $this->books->find($id) ?? throw BookNotFound::withId($id);

        $this->checkIsbnIsFree($id, $changes);
        $this->checkCategoriesExist($changes);

        if ($changes->title() !== null) {
            $book->retitle($changes->title());
        }
        if ($changes->authors() !== null) {
            $book->creditAuthors(...$changes->authors());
        }
        if ($changes->changesIsbn()) {
            $book->assignIsbn($changes->isbn());
        }
        if ($changes->changesCoverUrl()) {
            $book->changeCover($changes->coverUrl());
        }
        if ($changes->changesSummary()) {
            $book->summarize($changes->summary());
        }
        if ($changes->changesReadingNotes()) {
            $book->writeNotes($changes->readingNotes());
        }
        if ($changes->changesInspectionalNotes()) {
            $book->writeInspectionalNotes($changes->inspectionalNotes());
        }
        if ($changes->status() !== null) {
            $changes->status() === Status::OnShelf ? $book->moveToShelf() : $book->moveToWishlist();
        }
        if ($changes->depth() !== null) {
            $book->setDepth($changes->depth());
        }
        if ($changes->categoryIds() !== null) {
            foreach ($book->categoryIds() as $current) {
                $book->uncategorize($current);
            }
            foreach ($changes->categoryIds() as $wanted) {
                $book->categorize($wanted);
            }
        }

        $this->books->save($book);

        return $book;
    }

    private function checkIsbnIsFree(BookId $id, BookChanges $changes): void
    {
        $isbn = $changes->isbn();
        if (! $changes->changesIsbn() || $isbn === null) {
            return;
        }

        foreach ($this->books->all() as $other) {
            if (! $other->id()->equals($id) && $other->isbn()?->equals($isbn) === true) {
                throw BookAlreadyInCatalog::holding($isbn, $other);
            }
        }
    }

    private function checkCategoriesExist(BookChanges $changes): void
    {
        foreach ($changes->categoryIds() ?? [] as $categoryId) {
            $this->categories->find($categoryId) ?? throw CategoryNotFound::withId($categoryId);
        }
    }
}
