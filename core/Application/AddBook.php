<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Text;
use Bathys\Ports\BookRepository;
use Bathys\Ports\Clock;
use Bathys\Ports\EnrichmentRequests;
use Bathys\Ports\IdGenerator;

/**
 * A use case: one thing a person can do with the app, written as a small class
 * with one method. It builds domain objects and talks to the outside only
 * through ports, so controllers and tests call it the same way.
 *
 * Adding a book the catalog already holds (same ISBN) is not an error in one
 * case: a wanted book that is now being added for the shelf has simply been
 * bought, so it moves to the shelf, and the result says so. Every other repeat is refused.
 * The same rule holds for a repeated title (spec decision 30), after the ISBN check.
 */
final class AddBook
{
    public function __construct(
        private BookRepository $books,
        private IdGenerator $ids,
        private Clock $clock,
        private EnrichmentRequests $enrichment,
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
                $moved = $this->moveIfBought($existing, $status);

                return $moved ?? throw BookAlreadyInCatalog::holding($isbn, $existing);
            }
        }

        $sameTitle = $this->booksWithSameTitle($title, $authors);
        if (count($sameTitle) === 1) {
            return $this->moveIfBought($sameTitle[0], $status) ?? throw BookAlreadyInCatalog::sameTitle($sameTitle[0]);
        }
        if ($sameTitle !== []) {
            // Several books match (for example, no authors were given). Moving one
            // would be a guess, so refuse, naming an owned one if there is one.
            $owned = array_values(array_filter($sameTitle, static fn (Book $book): bool => $book->isOnShelf()));

            throw BookAlreadyInCatalog::sameTitle($owned[0] ?? $sameTitle[0]);
        }

        $book = Book::add($this->ids->nextBookId(), $title, $this->clock->now(), $status);
        $book->creditAuthors(...$authors);
        $book->assignIsbn($isbn);
        $book->changeCover($coverUrl);

        $this->books->save($book);
        $this->enrichment->request($book->id());

        return BookAdded::created($book);
    }

    /** A wanted book added for the shelf has been bought: move it, or return null for any other repeat. */
    private function moveIfBought(Book $existing, Status $status): ?BookAdded
    {
        if (! $existing->isWanted() || $status !== Status::OnShelf) {
            return null;
        }

        $existing->moveToShelf();
        $this->books->save($existing);

        return BookAdded::movedFromWishlist($existing);
    }

    /**
     * Spec decision 30: the same title (ignoring case and spacing) is the same
     * book when an author is shared or either side lists none.
     *
     * @param  list<Author>  $authors
     * @return list<Book>
     */
    private function booksWithSameTitle(Title $title, array $authors): array
    {
        $wanted = self::comparable($title);
        $matches = [];

        foreach ($this->books->all() as $book) {
            if (self::comparable($book->title()) !== $wanted) {
                continue;
            }
            if ($authors === [] || $book->authors() === [] || self::sharesAnAuthor($book->authors(), $authors)) {
                $matches[] = $book;
            }
        }

        return $matches;
    }

    /**
     * @param  list<Author>  $left
     * @param  list<Author>  $right
     */
    private static function sharesAnAuthor(array $left, array $right): bool
    {
        foreach ($left as $a) {
            foreach ($right as $b) {
                // Ignoring case and spacing: a name typed by hand or by Claude may differ in capitals.
                if (mb_strtolower(Text::normalize($a->toString())) === mb_strtolower(Text::normalize($b->toString()))) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function comparable(Title $title): string
    {
        return mb_strtolower(Text::normalize($title->toString()));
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
