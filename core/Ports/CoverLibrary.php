<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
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
}
