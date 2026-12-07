<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Category\Category;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookRepository;
use Bathys\Ports\CategoryRepository;
use Bathys\Ports\CoverLibrary;

/**
 * Fills in what a book is missing: a cover, an ISBN, a summary, categories.
 * It only ever fills empty fields, so it never undoes something Ryan set, and
 * it never creates categories. Both outside sources may know nothing or fail
 * (they return null); then the book is left as it was.
 */
final class EnrichBook
{
    public const MAX_CATEGORIES = 2;

    public function __construct(
        private BookRepository $books,
        private CategoryRepository $categories,
        private CoverLibrary $covers,
        private BookDescriber $describer,
    ) {}

    public function execute(BookId $id): void
    {
        $book = $this->books->find($id);
        if ($book === null) {
            return;
        }

        $changed = $this->fillCoverAndIsbn($book);
        $changed = $this->fillDescription($book) || $changed;

        if ($changed) {
            $this->books->save($book);
        }
    }

    private function fillCoverAndIsbn(Book $book): bool
    {
        if ($book->coverUrl() !== null && $book->hasIsbn()) {
            return false;
        }

        $found = $this->covers->coverFor($book->id(), $book->title(), $book->authors(), $book->isbn());
        if ($found === null) {
            return false;
        }

        $changed = false;
        if ($book->coverUrl() === null) {
            $book->changeCover($found->coverUrl);
            $changed = true;
        }
        if (! $book->hasIsbn() && $found->isbn !== null && ! $this->otherBookHolds($book, $found->isbn)) {
            $book->assignIsbn($found->isbn);
            $changed = true;
        }

        return $changed;
    }

    private function fillDescription(Book $book): bool
    {
        if ($book->summary() !== null && $book->categoryIds() !== []) {
            return false;
        }

        $known = $this->categories->all();
        $names = array_map(static fn (Category $category): string => $category->name()->toString(), $known);

        $description = $this->describer->describe($book->title(), $book->authors(), $names);
        if ($description === null) {
            return false;
        }

        $changed = false;
        if ($book->summary() === null && $description->summary !== null) {
            $book->summarize($description->summary);
            $changed = true;
        }
        if ($book->categoryIds() === []) {
            foreach ($this->matchingCategories($known, $description->categoryNames) as $category) {
                $book->categorize($category->id());
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * Existing categories whose names match, ignoring case and spacing. Unknown
     * names and repeats are dropped, and at most MAX_CATEGORIES are returned.
     *
     * @param  list<Category>  $known
     * @param  list<string>  $names
     * @return list<Category>
     */
    private function matchingCategories(array $known, array $names): array
    {
        $matches = [];

        foreach ($names as $name) {
            $wanted = mb_strtolower(trim($name));

            foreach ($known as $category) {
                if (mb_strtolower($category->name()->toString()) === $wanted && ! in_array($category, $matches, false)) {
                    $matches[] = $category;
                }
            }
        }

        return array_slice($matches, 0, self::MAX_CATEGORIES);
    }

    private function otherBookHolds(Book $book, Isbn $isbn): bool
    {
        foreach ($this->books->all() as $other) {
            if (! $other->id()->equals($book->id()) && $other->isbn()?->equals($isbn) === true) {
                return true;
            }
        }

        return false;
    }
}
