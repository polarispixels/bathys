<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Category\Category;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookDescription;
use Bathys\Ports\BookRepository;
use Bathys\Ports\CategoryRepository;
use Bathys\Ports\CoverLibrary;
use Bathys\Ports\FoundCover;

/**
 * Fills in what a book is missing: a cover, an ISBN, a summary, categories, inspectional notes.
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

    /**
     * The outside calls are slow, so the book can change while they run. We
     * load it once to see what is missing, make the calls, then load it again
     * and fill only what is still empty on that fresh copy.
     */
    public function execute(BookId $id): void
    {
        $book = $this->books->find($id);
        if ($book === null) {
            return;
        }

        $found = $this->lookUpCover($book);
        $known = $this->categories->all();
        $description = $this->lookUpDescription($book, $known);

        $fresh = $this->books->find($id);
        if ($fresh === null) {
            return;
        }

        $changed = $this->applyCoverAndIsbn($fresh, $found);
        $changed = $this->applyDescription($fresh, $description, $known) || $changed;

        if ($changed) {
            $this->books->save($fresh);
        }
    }

    /**
     * The cover follows the ISBN (spec decision 34). A book with an ISBN gets
     * that edition's cover or none; the title search never fills it. Only a
     * book without an ISBN is searched, and the search records the edition it found.
     */
    private function lookUpCover(Book $book): ?FoundCover
    {
        $wantCover = $book->coverUrl() === null;
        $isbn = $book->isbn();

        if ($isbn !== null) {
            $cover = $wantCover ? $this->covers->coverForIsbn($book->id(), $isbn) : null;

            return $cover === null ? null : new FoundCover($cover);
        }

        return $this->covers->coverFor($book->id(), $book->title(), $book->authors(), $wantCover);
    }

    /** @param  list<Category>  $known */
    private function lookUpDescription(Book $book, array $known): ?BookDescription
    {
        if ($book->summary() !== null && $book->categoryIds() !== [] && $book->inspectionalNotes() !== null) {
            return null;
        }

        $names = array_map(static fn (Category $category): string => $category->name()->toString(), $known);

        return $this->describer->describe($book->title(), $book->authors(), $names, $this->libraryTitles($book));
    }

    /**
     * The other books in the catalog, so the describer can suggest pairings from the library.
     *
     * @return list<string>
     */
    private function libraryTitles(Book $book): array
    {
        $titles = [];
        foreach ($this->books->all() as $other) {
            if ($other->id()->equals($book->id())) {
                continue;
            }
            $first = $other->authors()[0] ?? null;
            $titles[] = $other->title()->toString().($first === null ? '' : ' by '.$first->toString());
        }

        return $titles;
    }

    private function applyCoverAndIsbn(Book $book, ?FoundCover $found): bool
    {
        if ($found === null) {
            return false;
        }

        $changed = false;
        if ($book->coverUrl() === null && $found->coverUrl !== null) {
            $book->changeCover($found->coverUrl);
            $changed = true;
        }
        if (! $book->hasIsbn() && $found->isbn !== null && ! $this->otherBookHolds($book, $found->isbn)) {
            $book->assignIsbn($found->isbn);
            $changed = true;
        }

        return $changed;
    }

    /** @param  list<Category>  $known */
    private function applyDescription(Book $book, ?BookDescription $description, array $known): bool
    {
        if ($description === null) {
            return false;
        }

        $changed = false;
        if ($book->summary() === null && $description->summary !== null) {
            $book->summarize($description->summary);
            $changed = true;
        }
        if ($book->inspectionalNotes() === null && $description->inspectionalNotes !== null) {
            $book->writeInspectionalNotes($description->inspectionalNotes);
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
