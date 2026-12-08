<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Isbn;
use Bathys\Ports\BookRepository;
use Bathys\Ports\CoverLibrary;

/**
 * Chooses which edition a book is (spec decision 34): sets its ISBN and
 * replaces its cover with that edition's cover. When the edition has no cover
 * the old one stays and the result says so. The previous cover file is deleted
 * only after the book is saved, so a failed save never loses the image the
 * book still points at.
 */
final class SetEdition
{
    public function __construct(
        private BookRepository $books,
        private CoverLibrary $covers,
    ) {}

    public function execute(BookId $id, Isbn $isbn): SetEditionResult
    {
        $book = $this->books->find($id) ?? throw BookNotFound::withId($id);

        foreach ($this->books->all() as $other) {
            if (! $other->id()->equals($id) && $other->isbn()?->equals($isbn) === true) {
                throw BookAlreadyInCatalog::holding($isbn, $other);
            }
        }

        $previous = $book->coverUrl();
        $book->assignIsbn($isbn);

        $cover = $this->covers->coverForIsbn($id, $isbn);
        if ($cover !== null) {
            $book->changeCover($cover);
        }

        $this->books->save($book);

        if ($cover !== null && $previous !== null && ! $previous->equals($cover)) {
            $this->covers->discardCover($id, $previous, $cover);
        }

        return new SetEditionResult($book, $cover !== null);
    }
}
