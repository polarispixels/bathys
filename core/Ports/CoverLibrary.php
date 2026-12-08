<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;

/** A port to a source of book covers. The book id names the stored file. Returns null when nothing is found or the source fails. */
interface CoverLibrary
{
    /**
     * With $wantCover false, nothing is downloaded or stored: the library only
     * looks up the ISBN, and only when $isbn is null.
     *
     * @param  list<Author>  $authors
     */
    public function coverFor(BookId $id, Title $title, array $authors, ?Isbn $isbn, bool $wantCover = true): ?FoundCover;

    /**
     * The cover of the edition this ISBN names, stored and ready to serve, or
     * null when that edition has no usable cover. It never falls back to a search.
     */
    public function coverForIsbn(BookId $id, Isbn $isbn): ?CoverUrl;

    /**
     * Delete a cover file that was stored for this book, now that nothing uses
     * it. An address that is not one of our stored files for this book is left
     * alone; this never errors.
     */
    public function discardCover(BookId $id, CoverUrl $cover): void;
}
